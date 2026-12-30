use std::sync::Arc;
use std::time::Duration;

use bytes::Bytes;
use hyper::Method;
use hyper::header::{ACCEPT, HeaderMap, HeaderValue};
use serde::Serialize;
use serde_json::value::RawValue;
use tokio::time::{Instant, MissedTickBehavior, interval_at};

use crate::api::{Api, Outcome, Verdict};
use crate::buffers::Buffers;
use crate::config::{Heartbeat, Service};
use crate::http::{Client, Outgoing};
use crate::log;
use crate::retry::random_fraction;

const REPORT_LIMIT: usize = 256 * 1024;
const LONGEST_FIRST_WAIT: Duration = Duration::from_secs(5);

#[derive(Serialize)]
#[serde(rename_all = "camelCase")]
struct HealthDelivery<'a> {
    service: &'a str,
    #[serde(skip_serializing_if = "Option::is_none")]
    kind: Option<&'a str>,
    http_status: Option<u16>,
    report: Option<&'a RawValue>,
    #[serde(skip_serializing_if = "Option::is_none")]
    error: Option<&'a str>,
}

#[derive(Serialize)]
#[serde(rename_all = "camelCase")]
struct HeartbeatDelivery<'a> {
    service: &'a str,
    kind: &'static str,
    expected_every_seconds: u64,
    release: &'static str,
    status: &'static str,
    summary: Option<String>,
}

/// What one service answered to one reading.
pub struct Reading {
    pub status: Option<u16>,
    pub report: Option<Box<RawValue>>,
    pub error: Option<String>,
}

pub async fn read_service(client: &Client, service: &Service) -> Reading {
    let mut headers = HeaderMap::new();
    headers.insert(
        ACCEPT,
        HeaderValue::from_static("application/health+json, application/json"),
    );
    let answer = client
        .send(Outgoing {
            method: Method::GET,
            address: &service.address,
            socket: service.socket.as_ref(),
            headers,
            body: Bytes::new(),
            time_limit: service.time_limit,
            answer_limit: REPORT_LIMIT,
        })
        .await;

    match answer {
        Ok(answer) => {
            let report = parse_report(&answer.body);
            let error = report
                .is_none()
                .then(|| "The answer is not a health report".to_owned());

            Reading {
                status: Some(answer.status),
                report,
                error,
            }
        }
        Err(failure) => Reading {
            status: None,
            report: None,
            error: Some(format!("The service gave no report, {failure}")),
        },
    }
}

fn parse_report(body: &[u8]) -> Option<Box<RawValue>> {
    let report: Box<RawValue> = serde_json::from_slice(body).ok()?;

    report.get().starts_with('{').then_some(report)
}

/// Remembers the last result, so only a change is worth a log line.
#[derive(Default)]
struct Reporting {
    is_failing: bool,
    silent_until: Option<Instant>,
}

impl Reporting {
    fn must_stay_silent(&self) -> bool {
        self.silent_until
            .is_some_and(|until| Instant::now() < until)
    }

    fn after(&mut self, subject: &str, outcome: &Outcome) {
        let has_failed = outcome.verdict != Verdict::Delivered;
        self.silent_until = outcome.wait.map(|wait| Instant::now() + wait);

        if has_failed && !self.is_failing {
            log::warning(format_args!(
                "{subject}: the monitor did not take the report, {}",
                outcome.reason
            ));
        } else if !has_failed && self.is_failing {
            log::info(format_args!("{subject}: reporting works again"));
        }

        self.is_failing = has_failed;
    }
}

pub async fn watch_service(client: Arc<Client>, api: Arc<Api>, service: Service) {
    let mut timer = spread_interval(service.every);
    let mut reporting = Reporting::default();
    let mut was_answering = true;

    loop {
        timer.tick().await;

        if reporting.must_stay_silent() {
            continue;
        }

        let reading = read_service(&client, &service).await;
        let is_answering = reading.report.is_some();

        if is_answering != was_answering {
            log::info(format_args!(
                "{}: {}",
                service.name,
                reading.error.as_deref().unwrap_or("reports again")
            ));
            was_answering = is_answering;
        }

        let outcome = api
            .report_health(&HealthDelivery {
                service: &service.name,
                kind: service.kind.as_deref(),
                http_status: reading.status,
                report: reading.report.as_deref(),
                error: reading.error.as_deref(),
            })
            .await;
        reporting.after(&service.name, &outcome);
    }
}

pub async fn send_heartbeats(
    api: Arc<Api>,
    heartbeat: Heartbeat,
    application_name: String,
    application: usize,
    buffers: Arc<Buffers>,
) {
    let mut timer = spread_interval(heartbeat.every);
    let mut reporting = Reporting::default();
    let mut reported_losses = 0;

    loop {
        timer.tick().await;

        if reporting.must_stay_silent() {
            continue;
        }

        let losses = buffers.lost_messages(application);
        let new_losses = losses.saturating_sub(reported_losses);
        let has_losses = new_losses > 0;
        let outcome = api
            .report_heartbeat(&HeartbeatDelivery {
                service: &heartbeat.name,
                kind: "agent",
                expected_every_seconds: heartbeat.every.as_secs(),
                release: env!("CARGO_PKG_VERSION"),
                status: if has_losses { "warning" } else { "ok" },
                summary: has_losses.then(|| format!("{new_losses} messages were lost")),
            })
            .await;

        if outcome.verdict == Verdict::Delivered {
            reported_losses = losses;
        }

        reporting.after(&application_name, &outcome);
    }
}

fn spread_interval(every: Duration) -> tokio::time::Interval {
    let first_wait = every.min(LONGEST_FIRST_WAIT).mul_f64(random_fraction());
    let mut timer = interval_at(Instant::now() + first_wait, every);
    timer.set_missed_tick_behavior(MissedTickBehavior::Delay);

    timer
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn only_json_objects_are_reports() {
        assert!(parse_report(b" {\"status\":\"pass\"} ").is_some());

        let nested = "[".repeat(100_000);
        let refused: [&[u8]; 6] = [
            b"",
            b"ok",
            b"[]",
            b"{\"a\":}",
            b"{\"a\":\"\xff\"}",
            nested.as_bytes(),
        ];

        for body in refused {
            assert!(parse_report(body).is_none());
        }
    }
}
