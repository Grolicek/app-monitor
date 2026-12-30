use std::collections::VecDeque;
use std::io::{self, Write};
use std::path::PathBuf;
use std::sync::{Mutex, MutexGuard, PoisonError};
use std::time::Duration;

use bytes::Bytes;
use flate2::Compression;
use flate2::write::GzEncoder;
use tokio::sync::Notify;
use tokio::time::Instant;

use crate::state::Stored;

pub const BATCH_BYTES: usize = 6_000_000;

const BATCH_START: &[u8] = br#"{"records":["#;
const BATCH_END: &[u8] = b"]}";
const COMPRESSION_LEVEL: u32 = 4;
const BATCH_OVERHEAD_BYTES: usize = 256;
const FAILURES_IN_FRONT: u32 = 3;
const LARGEST_FAILURE_COUNT: u32 = 20;
const LARGEST_COUNT_BESIDE_DELIVERIES: u32 = 5;
const MINUTES_ASIDE: [u64; 4] = [5, 10, 20, 30];

#[derive(Clone)]
pub struct Batch {
    pub id: u64,
    pub body: Bytes,
    pub messages: u64,
    failures: u32,
    failures_beside_deliveries: u32,
    deliveries_seen: u64,
    aside_until: Option<Instant>,
    file: Option<PathBuf>,
}

impl Batch {
    fn new(id: u64, body: Vec<u8>, messages: u64) -> Self {
        Self {
            id,
            body: Bytes::from(body),
            messages,
            failures: 0,
            failures_beside_deliveries: 0,
            deliveries_seen: 0,
            aside_until: None,
            file: None,
        }
    }

    pub fn is_on_disk(&self) -> bool {
        self.file.is_some()
    }

    fn leave_disk(&self) {
        if let Some(file) = &self.file {
            let _ = std::fs::remove_file(file);
        }
    }

    /// Another failure would put the batch aside, or it is aside already.
    pub fn is_suspicious(&self) -> bool {
        self.failures + 1 >= FAILURES_IN_FRONT
    }

    pub fn is_aside(&self) -> bool {
        self.aside_until.is_some()
    }

    fn is_due(&self, now: Instant) -> bool {
        self.aside_until.is_none_or(|until| until <= now)
    }

    /// A failure while other batches arrive proves that the batch itself is the reason. Without such a proof it may
    /// be the victim of an outage and stays much longer.
    fn fail(&mut self, deliveries: u64) -> Fate {
        self.failures += 1;

        if self.is_aside() && deliveries > self.deliveries_seen {
            self.failures_beside_deliveries += 1;
        }

        self.deliveries_seen = deliveries;

        if self.failures >= LARGEST_FAILURE_COUNT
            || self.failures_beside_deliveries >= LARGEST_COUNT_BESIDE_DELIVERIES
        {
            return Fate::Dropped(self.failures);
        }

        if self.failures < FAILURES_IN_FRONT {
            return Fate::StaysInFront;
        }

        let step = usize::try_from(self.failures - FAILURES_IN_FRONT).unwrap_or(usize::MAX);
        let minutes = MINUTES_ASIDE.get(step).copied().unwrap_or(30);
        self.aside_until = Some(Instant::now() + Duration::from_secs(minutes * 60));

        Fate::Aside
    }

    fn stored_bytes(&self) -> usize {
        self.body.len() + BATCH_OVERHEAD_BYTES
    }
}

struct OpenBatch {
    encoder: GzEncoder<Vec<u8>>,
    raw_bytes: usize,
    messages: u64,
    opened_at: Instant,
}

impl OpenBatch {
    fn new(now: Instant) -> io::Result<Self> {
        let mut encoder = GzEncoder::new(Vec::new(), Compression::new(COMPRESSION_LEVEL));
        encoder.write_all(BATCH_START)?;

        Ok(Self {
            encoder,
            raw_bytes: 0,
            messages: 0,
            opened_at: now,
        })
    }

    fn add(&mut self, records: &[u8]) -> io::Result<()> {
        if self.messages > 0 {
            self.encoder.write_all(b",")?;
        }

        self.encoder.write_all(records)?;
        self.raw_bytes += records.len() + 1;
        self.messages += 1;

        Ok(())
    }

    fn seal(mut self, id: u64) -> io::Result<Batch> {
        self.encoder.write_all(BATCH_END)?;
        let mut body = self.encoder.finish()?;
        body.shrink_to_fit();

        Ok(Batch::new(id, body, self.messages))
    }

    fn stored_bytes(&self) -> usize {
        self.encoder.get_ref().len() + BATCH_OVERHEAD_BYTES
    }
}

#[derive(Default)]
struct Queue {
    open: Option<OpenBatch>,
    sealed: VecDeque<Batch>,
    sending: Option<u64>,
    deliveries: u64,
    next_id: u64,
    lost_messages: u64,
}

impl Queue {
    fn stored_bytes(&self) -> usize {
        let sealed: usize = self.sealed.iter().map(Batch::stored_bytes).sum();

        sealed + self.open.as_ref().map_or(0, OpenBatch::stored_bytes)
    }

    fn seal_open(&mut self) -> io::Result<()> {
        if let Some(open) = self.open.take() {
            let batch = open.seal(self.next_id)?;
            self.next_id += 1;
            self.sealed.push_back(batch);
        }

        Ok(())
    }

    fn drop_oldest(&mut self) -> Option<u64> {
        let oldest_waiting = self
            .sealed
            .iter()
            .position(|batch| Some(batch.id) != self.sending);
        let messages = match oldest_waiting.and_then(|index| self.sealed.remove(index)) {
            Some(batch) => {
                batch.leave_disk();
                batch.messages
            }
            None => self.open.take()?.messages,
        };
        self.lost_messages += messages;

        Some(messages)
    }

    fn remove(&mut self, id: u64) -> Option<Batch> {
        self.sending = None;
        let index = self.sealed.iter().position(|batch| batch.id == id)?;

        self.sealed.remove(index).inspect(Batch::leave_disk)
    }

    fn end_of_first_pause(&self) -> Option<Instant> {
        self.sealed
            .iter()
            .filter_map(|batch| batch.aside_until)
            .min()
    }
}

/// What happens to a batch after the server failed on it.
#[derive(Debug, PartialEq, Eq)]
pub enum Fate {
    StaysInFront,
    Aside,
    Dropped(u32),
}

pub enum Next {
    Ready(Batch),
    At(Instant),
    Empty,
}

/// Compressed records of every application within one shared memory limit.
pub struct Buffers {
    queues: Mutex<Vec<Queue>>,
    wakers: Vec<Notify>,
    limit_bytes: usize,
    batch_bytes: usize,
    batch_age: Duration,
}

impl Buffers {
    pub fn new(
        applications: usize,
        limit_bytes: usize,
        batch_bytes: usize,
        batch_age: Duration,
    ) -> Self {
        Self {
            queues: Mutex::new((0..applications).map(|_| Queue::default()).collect()),
            wakers: (0..applications).map(|_| Notify::new()).collect(),
            limit_bytes,
            batch_bytes,
            batch_age,
        }
    }

    /// Adds one message and returns how many older messages had to go.
    pub fn append(&self, application: usize, records: &[u8]) -> io::Result<u64> {
        let mut queues = self.lock();
        let Some(queue) = queues.get_mut(application) else {
            return Ok(0);
        };

        let would_overflow = queue
            .open
            .as_ref()
            .is_some_and(|open| open.raw_bytes + records.len() > self.batch_bytes);
        let mut needs_sender = false;

        if would_overflow {
            queue.seal_open()?;
            needs_sender = true;
        }

        let mut open = match queue.open.take() {
            Some(open) => open,
            None => {
                needs_sender = true;
                OpenBatch::new(Instant::now())?
            }
        };
        open.add(records)?;
        let is_full = open.raw_bytes >= self.batch_bytes;
        queue.open = Some(open);

        if is_full {
            queue.seal_open()?;
            needs_sender = true;
        }

        let dropped = self.enforce_limit(&mut queues);
        drop(queues);

        if needs_sender {
            self.wake(application);
        }

        Ok(dropped)
    }

    /// Returns the oldest batch that is not aside. It stays stored until it is released.
    pub fn next(&self, application: usize) -> io::Result<Next> {
        let mut queues = self.lock();
        let Some(queue) = queues.get_mut(application) else {
            return Ok(Next::Empty);
        };

        let now = Instant::now();

        if !queue.sealed.iter().any(|batch| batch.is_due(now)) {
            let sealed_at = queue
                .open
                .as_ref()
                .map(|open| open.opened_at + self.batch_age);

            if sealed_at.is_none_or(|sealed_at| now < sealed_at) {
                let due_at = sealed_at
                    .into_iter()
                    .chain(queue.end_of_first_pause())
                    .min();

                return Ok(due_at.map_or(Next::Empty, Next::At));
            }

            queue.seal_open()?;
        }

        Ok(match queue.sealed.iter().find(|batch| batch.is_due(now)) {
            Some(batch) => {
                queue.sending = Some(batch.id);
                Next::Ready(batch.clone())
            }
            None => Next::Empty,
        })
    }

    pub fn release(&self, application: usize, id: u64) {
        self.with(application, |queue| {
            queue.remove(id);
            queue.deliveries += 1;
        });
    }

    pub fn discard(&self, application: usize, batch: &Batch) {
        self.with(application, |queue| {
            queue.remove(batch.id);
            queue.lost_messages += batch.messages;
        });
    }

    pub fn keep(&self, application: usize) {
        self.with(application, |queue| queue.sending = None);
    }

    /// Counts a failure that only this batch can explain and lets others pass when it repeats.
    pub fn suspect(&self, application: usize, id: u64) -> Fate {
        let mut queues = self.lock();
        let Some(queue) = queues.get_mut(application) else {
            return Fate::StaysInFront;
        };
        queue.sending = None;
        let deliveries = queue.deliveries;
        let batch = queue.sealed.iter_mut().find(|batch| batch.id == id);
        let fate = batch.map_or(Fate::StaysInFront, |batch| batch.fail(deliveries));

        if let Fate::Dropped(_) = fate
            && let Some(batch) = queue.remove(id)
        {
            queue.lost_messages += batch.messages;
        }

        fate
    }

    pub fn seal(&self, application: usize) -> io::Result<()> {
        self.lock()
            .get_mut(application)
            .map_or(Ok(()), Queue::seal_open)
    }

    /// Puts batches of an earlier run in front and returns how many messages had to go.
    pub fn restore(&self, application: usize, stored: Vec<Stored>) -> u64 {
        let mut queues = self.lock();
        let Some(queue) = queues.get_mut(application) else {
            return 0;
        };

        for stored in stored {
            let mut batch = Batch::new(queue.next_id, stored.body, stored.messages);
            batch.file = Some(stored.file);
            queue.next_id += 1;
            queue.sealed.push_back(batch);
        }

        self.enforce_limit(&mut queues)
    }

    /// Everything that waits, sealed and in order.
    pub fn leftovers(&self, application: usize) -> Vec<Batch> {
        let _ = self.seal(application);

        self.lock()
            .get(application)
            .map(|queue| queue.sealed.iter().cloned().collect())
            .unwrap_or_default()
    }

    pub fn waiting_messages(&self) -> u64 {
        self.lock()
            .iter()
            .map(|queue| {
                let sealed: u64 = queue.sealed.iter().map(|batch| batch.messages).sum();

                sealed + queue.open.as_ref().map_or(0, |open| open.messages)
            })
            .sum()
    }

    pub fn lost_messages(&self, application: usize) -> u64 {
        self.lock()
            .get(application)
            .map_or(0, |queue| queue.lost_messages)
    }

    pub async fn changed(&self, application: usize) {
        match self.wakers.get(application) {
            Some(waker) => waker.notified().await,
            None => std::future::pending().await,
        }
    }

    pub fn wake(&self, application: usize) {
        if let Some(waker) = self.wakers.get(application) {
            waker.notify_one();
        }
    }

    fn enforce_limit(&self, queues: &mut [Queue]) -> u64 {
        let mut dropped = 0;

        while queues.iter().map(Queue::stored_bytes).sum::<usize>() > self.limit_bytes {
            let largest = queues.iter_mut().max_by_key(|queue| queue.stored_bytes());

            match largest.and_then(Queue::drop_oldest) {
                Some(messages) => dropped += messages,
                None => break,
            }
        }

        dropped
    }

    fn with(&self, application: usize, change: impl FnOnce(&mut Queue)) {
        if let Some(queue) = self.lock().get_mut(application) {
            change(queue);
        }
    }

    fn lock(&self) -> MutexGuard<'_, Vec<Queue>> {
        self.queues.lock().unwrap_or_else(PoisonError::into_inner)
    }
}

#[cfg(test)]
mod tests {
    use std::io::Read;

    use flate2::read::GzDecoder;

    use super::*;

    const AGE: Duration = Duration::from_secs(10);

    fn text(batch: &Batch) -> String {
        let mut text = String::new();
        GzDecoder::new(&batch.body[..])
            .read_to_string(&mut text)
            .unwrap();

        text
    }

    fn ready(buffers: &Buffers, application: usize) -> Batch {
        match buffers.next(application).unwrap() {
            Next::Ready(batch) => batch,
            _ => panic!("no batch is ready"),
        }
    }

    fn noise(length: usize) -> Vec<u8> {
        let mut state = 0x9e37_79b9_u32;

        (0..length)
            .map(|_| {
                state ^= state << 13;
                state ^= state >> 17;
                state ^= state << 5;
                (state >> 24) as u8
            })
            .collect()
    }

    #[tokio::test(start_paused = true)]
    async fn messages_join_after_ten_seconds() {
        let buffers = Buffers::new(1, 1_000_000, BATCH_BYTES, AGE);
        buffers.append(0, b"{\"a\":1},{\"a\":2}").unwrap();
        buffers.append(0, b"{\"a\":3}").unwrap();
        assert!(matches!(buffers.next(0).unwrap(), Next::At(_)));

        tokio::time::advance(AGE).await;
        let batch = ready(&buffers, 0);

        assert_eq!(text(&batch), r#"{"records":[{"a":1},{"a":2},{"a":3}]}"#);
        assert_eq!(batch.messages, 2);
        buffers.release(0, batch.id);
        assert!(matches!(buffers.next(0).unwrap(), Next::Empty));
    }

    #[tokio::test(start_paused = true)]
    async fn a_full_batch_is_ready_at_once_and_large_messages_stand_alone() {
        let buffers = Buffers::new(1, 1_000_000, 10, AGE);
        buffers.append(0, b"1").unwrap();
        buffers.append(0, b"\"a large message\"").unwrap();

        let first = ready(&buffers, 0);
        buffers.release(0, first.id);
        let second = ready(&buffers, 0);

        assert_eq!(text(&first), r#"{"records":[1]}"#);
        assert_eq!(text(&second), r#"{"records":["a large message"]}"#);
    }

    #[tokio::test(start_paused = true)]
    async fn the_oldest_data_of_the_largest_queue_is_dropped() {
        let buffers = Buffers::new(2, 40_000, 1, AGE);
        buffers.append(1, b"9").unwrap();
        let records: Vec<Vec<u8>> = (0..5).map(|_| noise(10_000)).collect();
        let dropped: u64 = records
            .iter()
            .map(|record| buffers.append(0, record).unwrap())
            .sum();

        assert_eq!(dropped, 2);
        assert_eq!(buffers.lost_messages(0), 2);
        assert_eq!(buffers.lost_messages(1), 0);
        assert_eq!(ready(&buffers, 0).id, 2);
        assert_eq!(text(&ready(&buffers, 1)), r#"{"records":[9]}"#);
    }

    async fn wait_until_ready(buffers: &Buffers) -> Batch {
        loop {
            match buffers.next(0).unwrap() {
                Next::Ready(batch) => return batch,
                Next::At(due_at) => tokio::time::advance(due_at - Instant::now()).await,
                Next::Empty => panic!("nothing is left"),
            }
        }
    }

    #[tokio::test(start_paused = true)]
    async fn a_poisoned_batch_steps_aside_and_is_dropped_in_the_end() {
        let buffers = Buffers::new(1, 1_000_000, 1, AGE);
        buffers.append(0, b"\"poison\"").unwrap();
        let started_at = Instant::now();
        let poison = ready(&buffers, 0).id;
        let mut deliveries = 0;
        let mut fates = Vec::new();

        while !matches!(fates.last(), Some(Fate::Dropped(_))) {
            let batch = wait_until_ready(&buffers).await;

            if batch.id == poison {
                fates.push(buffers.suspect(0, poison));
                buffers.append(0, b"1").unwrap();
            } else {
                buffers.release(0, batch.id);
                deliveries += 1;
            }
        }

        assert_eq!(
            fates[..3],
            [Fate::StaysInFront, Fate::StaysInFront, Fate::Aside]
        );
        assert_eq!(fates.last(), Some(&Fate::Dropped(8)));
        assert_eq!(deliveries, 7);
        assert!(started_at.elapsed() > Duration::from_secs(3600));
        assert_eq!(buffers.lost_messages(0), 1);
    }

    #[tokio::test(start_paused = true)]
    async fn an_outage_of_an_hour_loses_nothing() {
        let buffers = Buffers::new(1, 1_000_000, 1, AGE);
        let started_at = Instant::now();
        let mut appended = 0;

        while started_at.elapsed() < Duration::from_secs(3600) {
            buffers.append(0, b"1").unwrap();
            appended += 1;

            if let Next::Ready(batch) = buffers.next(0).unwrap() {
                assert!(!matches!(buffers.suspect(0, batch.id), Fate::Dropped(_)));
            }

            tokio::time::advance(Duration::from_secs(60)).await;
        }

        while buffers.waiting_messages() > 0 {
            let batch = wait_until_ready(&buffers).await;
            buffers.release(0, batch.id);
            appended -= batch.messages;
        }

        assert_eq!(appended, 0);
        assert_eq!(buffers.lost_messages(0), 0);
    }

    #[tokio::test(start_paused = true)]
    async fn a_lonely_batch_that_never_arrives_is_dropped_after_hours() {
        let buffers = Buffers::new(1, 1_000_000, 1, AGE);
        buffers.append(0, b"1").unwrap();
        let started_at = Instant::now();
        let mut fate = Fate::Aside;

        while !matches!(fate, Fate::Dropped(_)) {
            let batch = wait_until_ready(&buffers).await;
            fate = buffers.suspect(0, batch.id);
        }

        assert_eq!(fate, Fate::Dropped(20));
        assert!(started_at.elapsed() > Duration::from_secs(6 * 3600));
        assert!(matches!(buffers.next(0).unwrap(), Next::Empty));
    }

    #[tokio::test(start_paused = true)]
    async fn a_batch_aside_is_the_first_to_go_when_memory_is_short() {
        let buffers = Buffers::new(1, 25_000, 1, AGE);
        buffers.append(0, &noise(10_000)).unwrap();
        let aside = ready(&buffers, 0).id;

        for _ in 0..3 {
            buffers.suspect(0, aside);
        }

        buffers.append(0, &noise(10_000)).unwrap();
        let sending = ready(&buffers, 0).id;
        assert_ne!(sending, aside);
        buffers.append(0, &noise(10_000)).unwrap();

        assert_eq!(buffers.lost_messages(0), 1);
        assert_eq!(ready(&buffers, 0).id, sending);
    }

    #[tokio::test(start_paused = true)]
    async fn a_batch_on_its_way_is_not_dropped() {
        let buffers = Buffers::new(1, 25_000, 1, AGE);
        buffers.append(0, &noise(10_000)).unwrap();
        let sending = ready(&buffers, 0);
        buffers.append(0, &noise(10_000)).unwrap();
        buffers.append(0, &noise(10_000)).unwrap();

        assert_eq!(buffers.lost_messages(0), 1);
        buffers.keep(0);
        assert_eq!(ready(&buffers, 0).id, sending.id);
        buffers.release(0, sending.id);
        assert_eq!(ready(&buffers, 0).id, 2);
    }
}
