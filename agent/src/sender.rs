use std::sync::Arc;
use std::time::Duration;

use tokio::sync::watch;
use tokio::time::{Instant, sleep_until};

use crate::api::{Api, Outcome, Session, Verdict};
use crate::buffers::{Batch, Buffers, Fate, Next};
use crate::log;
use crate::retry::delay_after;

const PAUSE_WITHOUT_ORDER: Duration = Duration::from_secs(15 * 60);
const LONGEST_SLEEP: Duration = Duration::from_secs(3600);

/// Sends the batches of one application, one after another.
pub struct Sender {
    name: String,
    application: usize,
    api: Arc<Api>,
    buffers: Arc<Buffers>,
    session: Option<Session>,
    sign_in_at: Instant,
    sign_in_failures: u32,
    send_at: Instant,
    send_failures: u32,
    must_wait: bool,
}

impl Sender {
    pub fn new(name: String, application: usize, api: Arc<Api>, buffers: Arc<Buffers>) -> Self {
        let now = Instant::now();

        Self {
            name,
            application,
            api,
            buffers,
            session: None,
            sign_in_at: now,
            sign_in_failures: 0,
            send_at: now,
            send_failures: 0,
            must_wait: false,
        }
    }

    pub async fn run(mut self, mut shutdown: watch::Receiver<bool>) {
        while !*shutdown.borrow() {
            let wake_at = self.work().await;

            if let Some(wake_at) = wake_at {
                tokio::select! {
                    () = sleep_until(wake_at) => {}
                    () = self.buffers.changed(self.application) => {}
                    _ = shutdown.changed() => {}
                }
            }
        }

        self.drain().await;
    }

    /// Does one step and returns when the next one is due, or `None` for now.
    async fn work(&mut self) -> Option<Instant> {
        let now = Instant::now();

        if now >= self.sign_in_at {
            self.sign_in().await;
            return None;
        }

        let idle_until = self.sign_in_at.min(now + LONGEST_SLEEP);

        if !self.has_session() {
            return Some(idle_until);
        }

        if now < self.send_at {
            return Some(idle_until.min(self.send_at));
        }

        match self.next_batch() {
            Next::Ready(batch) => {
                self.deliver(batch).await;
                None
            }
            Next::At(due_at) => Some(idle_until.min(due_at)),
            Next::Empty => Some(idle_until),
        }
    }

    async fn drain(&mut self) {
        if self.must_wait {
            return;
        }

        if self.buffers.seal(self.application).is_err() {
            return;
        }

        while let Next::Ready(batch) = self.next_batch() {
            if !self.has_session() {
                self.sign_in().await;
            }

            if !self.has_session() || !self.deliver(batch).await {
                return;
            }
        }
    }

    fn next_batch(&self) -> Next {
        self.buffers.next(self.application).unwrap_or_else(|_| {
            log::error(format_args!(
                "{}: a batch could not be compressed and was dropped",
                self.name
            ));

            Next::Empty
        })
    }

    fn has_session(&self) -> bool {
        self.session
            .as_ref()
            .is_some_and(|session| Instant::now() < session.expires_at)
    }

    async fn sign_in(&mut self) {
        match self.api.authenticate().await {
            Ok(session) => {
                if self.session.is_none() || self.sign_in_failures > 0 {
                    log::info(format_args!("{}: signed in to the monitor", self.name));
                }

                self.sign_in_at = session.refresh_at;
                self.sign_in_failures = 0;
                self.must_wait = false;
                self.session = Some(session);
            }
            Err(outcome) => {
                self.sign_in_failures += 1;

                let wait = outcome
                    .wait
                    .unwrap_or_else(|| delay_after(self.sign_in_failures));
                self.sign_in_at = Instant::now() + wait;
                self.report_failure("signing in failed", &outcome, wait, self.sign_in_failures);
            }
        }
    }

    async fn deliver(&mut self, batch: Batch) -> bool {
        let Some(session) = &self.session else {
            return false;
        };
        let started_at = Instant::now();
        let outcome = self.api.deliver(session, batch.body.clone()).await;

        match outcome.verdict {
            Verdict::Delivered => {
                self.buffers.release(self.application, batch.id);
                self.after_success(&batch, started_at);
                true
            }
            Verdict::Stopped => {
                if outcome.was_accepted {
                    self.buffers.release(self.application, batch.id);
                } else {
                    self.buffers.keep(self.application);
                }

                let wait = outcome.wait.unwrap_or(PAUSE_WITHOUT_ORDER);
                self.session = None;
                self.sign_in_at = Instant::now() + wait;
                self.must_wait = true;
                log::warning(format_args!(
                    "{}: the monitor asks for a pause of {} seconds, {}",
                    self.name,
                    wait.as_secs(),
                    outcome.reason
                ));
                false
            }
            Verdict::Refused => {
                self.buffers.discard(self.application, &batch);
                self.send_failures = 0;
                log::error(format_args!(
                    "{}: the monitor refused {} messages, {}",
                    self.name, batch.messages, outcome.reason
                ));
                true
            }
            Verdict::SignInAgain => {
                self.buffers.keep(self.application);
                self.session = None;
                self.after_failure(&outcome, &batch);
                self.sign_in_at = Instant::now() + outcome.wait.unwrap_or_default();
                self.must_wait = false;
                false
            }
            Verdict::TryLater => {
                self.buffers.keep(self.application);
                self.after_failure(&outcome, &batch);

                if outcome.may_be_the_batch {
                    self.suspect(&batch).await;
                }

                false
            }
        }
    }

    /// A batch is to blame only while the rest of the server works, so signing in tells it from an outage.
    async fn suspect(&mut self, batch: &Batch) {
        if batch.is_suspicious() {
            self.sign_in().await;

            if self.sign_in_failures > 0 {
                return;
            }
        }

        match self.buffers.suspect(self.application, batch.id) {
            Fate::Aside if !batch.is_aside() => log::warning(format_args!(
                "{}: the monitor fails on {} messages, others are sent before them",
                self.name, batch.messages
            )),
            Fate::Dropped(failures) => log::error(format_args!(
                "{}: {} messages were dropped, because the monitor failed on them {failures} times",
                self.name, batch.messages
            )),
            Fate::Aside | Fate::StaysInFront => {}
        }
    }

    fn after_success(&mut self, batch: &Batch, started_at: Instant) {
        if self.send_failures > 0 {
            log::info(format_args!("{}: sending works again", self.name));
        }

        self.send_failures = 0;
        self.must_wait = false;
        log::debug(format_args!(
            "{}: sent {} messages as {} bytes in {} ms",
            self.name,
            batch.messages,
            batch.body.len(),
            started_at.elapsed().as_millis()
        ));
    }

    fn after_failure(&mut self, outcome: &Outcome, batch: &Batch) {
        self.send_failures += 1;
        let wait = outcome
            .wait
            .unwrap_or_else(|| delay_after(self.send_failures));
        self.must_wait = outcome.wait.is_some();
        self.send_at = Instant::now() + wait;

        if batch.is_aside() {
            log::debug(format_args!(
                "{}: the monitor failed again on {} messages, {}",
                self.name, batch.messages, outcome.reason
            ));
        } else {
            self.report_failure("sending failed", outcome, wait, self.send_failures);
        }
    }

    fn report_failure(&self, action: &str, outcome: &Outcome, wait: Duration, failures: u32) {
        let message = format!(
            "{}: {action}, {}, trying again in {} seconds",
            self.name,
            outcome.reason,
            wait.as_secs()
        );

        if failures.is_power_of_two() {
            log::warning(message);
        } else {
            log::debug(message);
        }
    }
}
