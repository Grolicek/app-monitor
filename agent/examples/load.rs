//! Measures an agent under load, see docs/agent.md.

use std::io::Read;
use std::sync::Arc;
use std::sync::atomic::{AtomicU64, Ordering};
use std::time::{Duration, Instant};

use flate2::read::GzDecoder;
use http_body_util::{BodyExt, Full};
use hyper::body::{Bytes, Incoming};
use hyper::server::conn::http1;
use hyper::service::service_fn;
use hyper::{Request, Response};
use hyper_util::rt::TokioIo;
use monitor_agent::secret::Secret;
use tokio::io::{AsyncReadExt, AsyncWriteExt};
use tokio::net::{TcpListener, TcpStream};
use tokio::time::{MissedTickBehavior, interval, sleep, timeout};

type Outcome<T> = Result<T, Box<dyn std::error::Error + Send + Sync>>;

const SERVER_ADDRESS: &str = "127.0.0.1:8961";
const AGENT_ADDRESS: &str = "127.0.0.1:2407";
const TOKEN: &str = "proof-token";
const RECORD_MARK: &[u8] = b"\"load_id\":";
const TICKS_PER_SECOND: f64 = 100.0;

#[derive(Default)]
struct Totals {
    records: AtomicU64,
    batches: AtomicU64,
    compressed_bytes: AtomicU64,
    raw_bytes: AtomicU64,
}

struct Usage {
    resident_kilobytes: u64,
    peak_kilobytes: u64,
    cpu_seconds: f64,
}

#[tokio::main(flavor = "current_thread")]
async fn main() -> Outcome<()> {
    let mut arguments = std::env::args().skip(1);
    let process: u32 = arguments
        .next()
        .ok_or("usage: load PID FIXTURE RATE SECONDS")?
        .parse()?;
    let fixture = std::fs::read_to_string(arguments.next().ok_or("no fixture")?)?;
    let rate: u64 = arguments.next().ok_or("no rate")?.parse()?;
    let seconds: u64 = arguments.next().ok_or("no duration")?.parse()?;
    let templates = Arc::new(read_templates(&fixture)?);

    let totals = Arc::new(Totals::default());
    let listener = TcpListener::bind(SERVER_ADDRESS).await?;
    tokio::spawn(serve(listener, totals.clone()));

    sleep(Duration::from_secs(20)).await;
    report("idle", &read_usage(process)?);
    let idle_from = read_usage(process)?.cpu_seconds;
    sleep(Duration::from_secs(30)).await;
    let before = read_usage(process)?;
    println!(
        "cpu while idle for 30 s: {:.2} s",
        before.cpu_seconds - idle_from
    );

    let accepted = send_load(templates, rate, seconds).await;
    report("after load", &read_usage(process)?);
    sleep(Duration::from_secs(15)).await;
    let after = read_usage(process)?;
    report("settled", &after);

    println!(
        "cpu for the load: {:.2} s",
        after.cpu_seconds - before.cpu_seconds
    );
    println!("messages sent: {}, accepted: {accepted}", rate * seconds);
    println!(
        "records received: {} in {} batches, {} raw bytes, {} compressed bytes",
        totals.records.load(Ordering::Relaxed),
        totals.batches.load(Ordering::Relaxed),
        totals.raw_bytes.load(Ordering::Relaxed),
        totals.compressed_bytes.load(Ordering::Relaxed),
    );

    Ok(())
}

fn read_templates(fixture: &str) -> Outcome<Vec<serde_json::Value>> {
    let mut fixture: serde_json::Value = serde_json::from_str(fixture)?;
    let records = fixture
        .get_mut("records")
        .and_then(serde_json::Value::as_array_mut)
        .ok_or("the fixture has no records")?;

    Ok(std::mem::take(records))
}

async fn send_load(templates: Arc<Vec<serde_json::Value>>, rate: u64, seconds: u64) -> u64 {
    let accepted = Arc::new(AtomicU64::new(0));
    let mut timer = interval(Duration::from_secs(1) / u32::try_from(rate).unwrap_or(1));
    timer.set_missed_tick_behavior(MissedTickBehavior::Burst);
    let started_at = Instant::now();

    for number in 0..rate * seconds {
        timer.tick().await;
        let message = build_message(&templates, number);
        let accepted = accepted.clone();
        tokio::spawn(async move {
            let sending = timeout(Duration::from_secs(5), send(&message));

            if matches!(sending.await, Ok(Ok(()))) {
                accepted.fetch_add(1, Ordering::Relaxed);
            }
        });
    }

    println!("load took {:.1} s", started_at.elapsed().as_secs_f64());
    sleep(Duration::from_secs(5)).await;

    accepted.load(Ordering::Relaxed)
}

fn build_message(templates: &[serde_json::Value], number: u64) -> Vec<u8> {
    let position = usize::try_from(number).unwrap_or(0) % templates.len().max(1);
    let mut record = templates.get(position).cloned().unwrap_or_default();
    let unique = Secret::new(format!("{number}")).hash();
    let unique = String::from_utf8_lossy(&unique).into_owned();

    if let Some(fields) = record.as_object_mut() {
        fields.insert("load_id".into(), number.into());
        fields.insert(
            "trace_id".into(),
            format!("{unique}-{number}-{unique}").into(),
        );
        fields.insert("duration".into(), (number * 7_919 % 1_000_003).into());
    }

    let hash = Secret::new(TOKEN.into()).hash();
    let content = format!("v1:{}:[{record}]", String::from_utf8_lossy(&hash));

    format!("{}:{content}", content.len()).into_bytes()
}

async fn send(message: &[u8]) -> Outcome<()> {
    let mut stream = TcpStream::connect(AGENT_ADDRESS).await?;
    stream.write_all(message).await?;
    let mut answer = [0; 4];
    stream.read_exact(&mut answer).await?;

    if &answer == b"2:OK" {
        Ok(())
    } else {
        Err("unexpected answer".into())
    }
}

async fn serve(listener: TcpListener, totals: Arc<Totals>) {
    while let Ok((stream, _)) = listener.accept().await {
        let totals = totals.clone();
        tokio::spawn(async move {
            let service = service_fn(|request| answer(request, totals.clone()));
            let _ = http1::Builder::new()
                .serve_connection(TokioIo::new(stream), service)
                .await;
        });
    }
}

async fn answer(request: Request<Incoming>, totals: Arc<Totals>) -> Outcome<Response<Full<Bytes>>> {
    let path = request.uri().path().to_owned();
    let body = request.into_body().collect().await?.to_bytes();

    if path == "/api/agent-auth" {
        let details = format!(
            r#"{{"token":"session","expires_in":3600,"refresh_in":3000,"ingest_url":"http://{SERVER_ADDRESS}/ingest"}}"#
        );

        return Ok(Response::new(Full::new(details.into())));
    }

    if path == "/ingest" {
        let mut text = Vec::new();
        GzDecoder::new(&body[..]).read_to_end(&mut text)?;
        let records = text
            .windows(RECORD_MARK.len())
            .filter(|window| *window == RECORD_MARK)
            .count();
        let count = |total: &AtomicU64, value: usize| {
            total.fetch_add(u64::try_from(value).unwrap_or(0), Ordering::Relaxed);
        };
        count(&totals.records, records);
        count(&totals.batches, 1);
        count(&totals.raw_bytes, text.len());
        count(&totals.compressed_bytes, body.len());
    }

    Ok(Response::new(Full::new(Bytes::from_static(b"{}"))))
}

fn read_usage(process: u32) -> Outcome<Usage> {
    let status = std::fs::read_to_string(format!("/proc/{process}/status"))?;
    let kilobytes = |key: &str| -> u64 {
        status
            .lines()
            .find_map(|line| line.strip_prefix(key))
            .and_then(|value| value.split_whitespace().next())
            .and_then(|value| value.parse().ok())
            .unwrap_or(0)
    };
    let statistics = std::fs::read_to_string(format!("/proc/{process}/stat"))?;
    let after_name = statistics.rsplit(')').next().unwrap_or_default();
    let ticks: f64 = after_name
        .split_whitespace()
        .skip(11)
        .take(2)
        .filter_map(|value| value.parse::<f64>().ok())
        .sum();

    Ok(Usage {
        resident_kilobytes: kilobytes("VmRSS:"),
        peak_kilobytes: kilobytes("VmHWM:"),
        cpu_seconds: ticks / TICKS_PER_SECOND,
    })
}

fn report(moment: &str, usage: &Usage) {
    println!(
        "{moment}: resident {} kB, peak {} kB",
        usage.resident_kilobytes, usage.peak_kilobytes
    );
}
