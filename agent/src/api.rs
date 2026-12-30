use std::sync::Arc;
use std::time::Duration;

use bytes::Bytes;
use hyper::Method;
use hyper::header::{
    ACCEPT, AUTHORIZATION, CONTENT_ENCODING, CONTENT_TYPE, HeaderMap, HeaderName, HeaderValue,
};
use serde::{Deserialize, Serialize};
use tokio::time::Instant;

use crate::http::{Address, Answer, Client, Failure, Outgoing};
use crate::log::printable;
use crate::retry::ordered_delay;
use crate::secret::Secret;

const AUTHENTICATION_PATH: &str = "/api/agent-auth";
const HEALTH_PATH: &str = "/api/v1/ingest/health";
const HEARTBEAT_PATH: &str = "/api/v1/ingest/heartbeat";
const SHORT_TIME_LIMIT: Duration = Duration::from_secs(10);
const BATCH_TIME_LIMIT: Duration = Duration::from_secs(30);
const ANSWER_LIMIT: usize = 64 * 1024;
const JSON: HeaderValue = HeaderValue::from_static("application/json");
const SERVER_NAME_HEADER: HeaderName = HeaderName::from_static("nightwatch-server");
const LONGEST_REASON: usize = 200;

pub struct Session {
    authorization: HeaderValue,
    ingest_address: Address,
    pub expires_at: Instant,
    pub refresh_at: Instant,
}

#[derive(Deserialize)]
struct SessionAnswer {
    token: String,
    expires_in: u32,
    refresh_in: u32,
    ingest_url: String,
}

/// What an answer of the server asks the agent to do.
#[derive(Default, Deserialize)]
struct Notice {
    #[serde(default)]
    message: Option<String>,
    #[serde(default)]
    stop: Option<bool>,
    #[serde(default)]
    refresh_in: Option<f64>,
}

#[derive(Debug, PartialEq, Eq)]
pub enum Verdict {
    Delivered,
    Stopped,
    SignInAgain,
    Refused,
    TryLater,
}

pub struct Outcome {
    pub verdict: Verdict,
    pub was_accepted: bool,
    pub may_be_the_batch: bool,
    pub wait: Option<Duration>,
    pub reason: String,
}

impl Outcome {
    fn from_failure(failure: &Failure) -> Self {
        Self {
            verdict: Verdict::TryLater,
            was_accepted: false,
            may_be_the_batch: true,
            wait: None,
            reason: failure.to_string(),
        }
    }

    fn from_answer(answer: &Answer) -> Self {
        let notice: Notice = serde_json::from_slice(&answer.body).unwrap_or_default();
        let wait = notice.refresh_in.map(ordered_delay).or(answer.retry_after);

        Self {
            verdict: judge(answer.status, notice.stop.unwrap_or(false)),
            was_accepted: is_success(answer.status),
            may_be_the_batch: answer.status >= 500 && wait.is_none(),
            wait,
            reason: describe(answer.status, notice.message.as_deref()),
        }
    }
}

fn is_success(status: u16) -> bool {
    (200..=299).contains(&status)
}

fn judge(status: u16, asks_to_stop: bool) -> Verdict {
    match status {
        401 | 403 => Verdict::SignInAgain,
        _ if asks_to_stop => Verdict::Stopped,
        _ if is_success(status) => Verdict::Delivered,
        400 | 413 | 415 | 422 => Verdict::Refused,
        _ => Verdict::TryLater,
    }
}

fn describe(status: u16, message: Option<&str>) -> String {
    match message {
        Some(message) if !message.is_empty() => {
            format!("status {status}, {}", printable(message, LONGEST_REASON))
        }
        _ => format!("status {status}"),
    }
}

/// The endpoints of the monitor for one application.
pub struct Api {
    client: Arc<Client>,
    server: Address,
    authorization: HeaderValue,
    host: HeaderValue,
}

impl Api {
    pub fn new(
        client: Arc<Client>,
        server: Address,
        token: &Secret,
        host: &str,
    ) -> Result<Self, String> {
        Ok(Self {
            client,
            server,
            authorization: bearer(token.reveal())
                .ok_or("The token contains characters that cannot be sent")?,
            host: HeaderValue::from_str(host)
                .map_err(|_| "The host name contains characters that cannot be sent")?,
        })
    }

    pub async fn authenticate(&self) -> Result<Session, Outcome> {
        let answer = self
            .post(
                &self.server.join(AUTHENTICATION_PATH),
                &self.authorization,
                Bytes::from_static(b"{}"),
                false,
                SHORT_TIME_LIMIT,
            )
            .await
            .map_err(|failure| Outcome::from_failure(&failure))?;

        if !is_success(answer.status) {
            return Err(Outcome::from_answer(&answer));
        }

        self.read_session(&answer).map_err(|reason| Outcome {
            verdict: Verdict::TryLater,
            was_accepted: false,
            may_be_the_batch: false,
            wait: None,
            reason: reason.to_owned(),
        })
    }

    pub async fn deliver(&self, session: &Session, batch: Bytes) -> Outcome {
        let sent = self
            .post(
                &session.ingest_address,
                &session.authorization,
                batch,
                true,
                BATCH_TIME_LIMIT,
            )
            .await;

        match sent {
            Ok(answer) => Outcome::from_answer(&answer),
            Err(failure) => Outcome::from_failure(&failure),
        }
    }

    pub async fn report_health(&self, report: &impl Serialize) -> Outcome {
        self.report(HEALTH_PATH, report).await
    }

    pub async fn report_heartbeat(&self, heartbeat: &impl Serialize) -> Outcome {
        self.report(HEARTBEAT_PATH, heartbeat).await
    }

    async fn report(&self, path: &'static str, content: &impl Serialize) -> Outcome {
        let Ok(body) = serde_json::to_vec(content) else {
            return Outcome {
                verdict: Verdict::Refused,
                was_accepted: false,
                may_be_the_batch: false,
                wait: None,
                reason: "the report cannot be written as JSON".into(),
            };
        };
        let sent = self
            .post(
                &self.server.join(path),
                &self.authorization,
                body.into(),
                false,
                SHORT_TIME_LIMIT,
            )
            .await;

        match sent {
            Ok(answer) => Outcome::from_answer(&answer),
            Err(failure) => Outcome::from_failure(&failure),
        }
    }

    async fn post(
        &self,
        address: &Address,
        authorization: &HeaderValue,
        body: Bytes,
        is_compressed: bool,
        time_limit: Duration,
    ) -> Result<Answer, Failure> {
        let mut headers = HeaderMap::new();
        headers.insert(ACCEPT, JSON);
        headers.insert(CONTENT_TYPE, JSON);
        headers.insert(AUTHORIZATION, authorization.clone());
        headers.insert(SERVER_NAME_HEADER, self.host.clone());

        if is_compressed {
            headers.insert(CONTENT_ENCODING, HeaderValue::from_static("gzip"));
        }

        self.client
            .send(Outgoing {
                method: Method::POST,
                address,
                socket: None,
                headers,
                body,
                time_limit,
                answer_limit: ANSWER_LIMIT,
            })
            .await
    }

    fn read_session(&self, answer: &Answer) -> Result<Session, &'static str> {
        let details: SessionAnswer = serde_json::from_slice(&answer.body)
            .map_err(|_| "the server did not answer like a monitor")?;
        let ingest_address = Address::parse(&details.ingest_url)
            .map_err(|_| "the server named an ingest address that is not valid")?;

        if self.server.is_secure() && !ingest_address.is_secure() {
            return Err("the server named an ingest address without https");
        }

        let now = Instant::now();
        let lifetime = ordered_delay(f64::from(details.expires_in));
        let refresh_in = ordered_delay(f64::from(details.refresh_in));

        Ok(Session {
            authorization: bearer(&details.token).ok_or("the session token is not valid")?,
            ingest_address,
            expires_at: now + lifetime,
            refresh_at: now + refresh_in.min(lifetime),
        })
    }
}

fn bearer(token: &str) -> Option<HeaderValue> {
    let mut value = HeaderValue::from_str(&format!("Bearer {token}")).ok()?;
    value.set_sensitive(true);

    Some(value)
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn answers_are_judged() {
        assert_eq!(judge(202, false), Verdict::Delivered);
        assert_eq!(judge(202, true), Verdict::Stopped);
        assert_eq!(judge(429, true), Verdict::Stopped);
        assert_eq!(judge(401, false), Verdict::SignInAgain);
        assert_eq!(judge(401, true), Verdict::SignInAgain);
        assert_eq!(judge(413, false), Verdict::Refused);
        assert_eq!(judge(422, false), Verdict::Refused);

        for status in [302, 404, 408, 429, 500, 503] {
            assert_eq!(judge(status, false), Verdict::TryLater);
        }
    }

    #[test]
    fn refresh_in_wins_over_retry_after() {
        let outcome = Outcome::from_answer(&Answer {
            status: 429,
            retry_after: Some(Duration::from_secs(5)),
            body: Bytes::from_static(br#"{"message":"a\nb","refresh_in":7}"#),
        });

        assert_eq!(outcome.wait, Some(Duration::from_secs(7)));
        assert!(!outcome.may_be_the_batch);
        assert_eq!(outcome.reason, "status 429, a b");
    }
}
