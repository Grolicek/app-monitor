use std::collections::VecDeque;
use std::io::{self, Write};
use std::sync::{Mutex, MutexGuard, PoisonError};
use std::time::Duration;

use bytes::Bytes;
use flate2::Compression;
use flate2::write::GzEncoder;
use tokio::sync::Notify;
use tokio::time::Instant;

pub const BATCH_BYTES: usize = 6_000_000;

const BATCH_START: &[u8] = br#"{"records":["#;
const BATCH_END: &[u8] = b"]}";
const COMPRESSION_LEVEL: u32 = 4;
const BATCH_OVERHEAD_BYTES: usize = 256;

#[derive(Clone)]
pub struct Batch {
    pub id: u64,
    pub body: Bytes,
    pub messages: u64,
}

impl Batch {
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

        Ok(Batch {
            id,
            body: Bytes::from(body),
            messages: self.messages,
        })
    }

    fn stored_bytes(&self) -> usize {
        self.encoder.get_ref().len() + BATCH_OVERHEAD_BYTES
    }
}

#[derive(Default)]
struct Queue {
    open: Option<OpenBatch>,
    sealed: VecDeque<Batch>,
    is_sending: bool,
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
        let oldest_waiting = usize::from(self.is_sending);
        let messages = match self.sealed.remove(oldest_waiting) {
            Some(batch) => batch.messages,
            None => self.open.take()?.messages,
        };
        self.lost_messages += messages;

        Some(messages)
    }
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

    /// Returns the oldest batch, which stays stored until it is released.
    pub fn next(&self, application: usize) -> io::Result<Next> {
        let mut queues = self.lock();
        let Some(queue) = queues.get_mut(application) else {
            return Ok(Next::Empty);
        };

        if queue.sealed.is_empty() {
            let Some(open) = &queue.open else {
                return Ok(Next::Empty);
            };
            let due_at = open.opened_at + self.batch_age;

            if Instant::now() < due_at {
                return Ok(Next::At(due_at));
            }

            queue.seal_open()?;
        }

        Ok(match queue.sealed.front() {
            Some(batch) => {
                queue.is_sending = true;
                Next::Ready(batch.clone())
            }
            None => Next::Empty,
        })
    }

    pub fn release(&self, application: usize, id: u64) {
        self.with(application, |queue| {
            queue.is_sending = false;

            if queue.sealed.front().is_some_and(|batch| batch.id == id) {
                queue.sealed.pop_front();
            }
        });
    }

    pub fn discard(&self, application: usize, batch: &Batch) {
        self.release(application, batch.id);
        self.with(application, |queue| queue.lost_messages += batch.messages);
    }

    pub fn keep(&self, application: usize) {
        self.with(application, |queue| queue.is_sending = false);
    }

    pub fn seal(&self, application: usize) -> io::Result<()> {
        self.lock()
            .get_mut(application)
            .map_or(Ok(()), Queue::seal_open)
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
