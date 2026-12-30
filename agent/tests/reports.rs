mod support;

use std::sync::Arc;

use monitor_agent::check::check;
use monitor_agent::status::status;
use rustls::ServerConfig;
use rustls::pki_types::{PrivateKeyDer, PrivatePkcs8KeyDer};
use serde_json::{Value, json};
use support::{FAST_RELAY, MockServer, Reply, RunningAgent, TOKEN, read_config, send};
use tokio::io::{AsyncReadExt, AsyncWriteExt};
use tokio::net::{TcpListener, UnixListener};
use tokio_rustls::TlsAcceptor;

const HEALTH: &str = "/api/v1/ingest/health";
const HEARTBEAT: &str = "/api/v1/ingest/heartbeat";

async fn answer_once<S>(mut stream: S, status: u16, body: &str)
where
    S: tokio::io::AsyncRead + tokio::io::AsyncWrite + Unpin,
{
    let mut request = [0; 2048];
    let _ = stream.read(&mut request).await;
    let answer = format!(
        "HTTP/1.1 {status} Status\r\ncontent-length: {}\r\n\r\n{body}",
        body.len()
    );
    let _ = stream.write_all(answer.as_bytes()).await;
}

async fn start_service(status: u16, body: String) -> String {
    let listener = TcpListener::bind("127.0.0.1:0").await.unwrap();
    let url = format!("http://{}/healthz", listener.local_addr().unwrap());
    tokio::spawn(async move {
        loop {
            let (stream, _) = listener.accept().await.unwrap();
            answer_once(stream, status, &body).await;
        }
    });

    url
}

fn service(name: &str, url: &str, extra: &str) -> String {
    format!(
        "\n[[services]]\nname = \"{name}\"\napplication = \"first\"\nurl = \"{url}\"\n\
         timeout_seconds = 1\n{extra}\n"
    )
}

fn health_of(server: &MockServer, name: &str) -> Option<Value> {
    server
        .received(HEALTH)
        .into_iter()
        .map(|received| received.body)
        .find(|body| body["service"] == name)
}

#[tokio::test]
async fn health_reports_and_failures_are_posted() {
    let server = MockServer::start().await;
    let failing = start_service(503, r#"{"status":"fail","checks":{}}"#.into()).await;
    let talkative = start_service(200, format!("\"{}\"", "x".repeat(300_000))).await;
    let confused = start_service(200, "<html>".into()).await;
    let silent = TcpListener::bind("127.0.0.1:0").await.unwrap();
    let silent_url = format!("http://{}/", silent.local_addr().unwrap());
    let socket = std::env::temp_dir().join(format!("monitor-agent-{}.sock", std::process::id()));
    let _ = std::fs::remove_file(&socket);
    let local = UnixListener::bind(&socket).unwrap();
    tokio::spawn(async move {
        loop {
            let (stream, _) = local.accept().await.unwrap();
            answer_once(stream, 200, r#"{"status":"pass"}"#).await;
        }
    });
    let services = [
        service("failing", &failing, "kind = \"node\""),
        service("talkative", &talkative, ""),
        service("confused", &confused, ""),
        service("silent", &silent_url, ""),
        service("absent", "http://127.0.0.1:9/", ""),
        service(
            "local",
            "http://localhost/healthz",
            &format!("socket = \"{}\"", socket.display()),
        ),
    ]
    .concat();
    let agent = RunningAgent::start(
        &format!("http://{}", server.address),
        &format!("{FAST_RELAY}\n{services}"),
    );

    server.wait_for(HEALTH, 6).await;
    let find = |name: &str| health_of(&server, name).unwrap();
    assert_eq!(
        find("failing"),
        json!({
            "service": "failing",
            "kind": "node",
            "httpStatus": 503,
            "report": {"status": "fail", "checks": {}},
        })
    );
    assert_eq!(find("local")["report"], json!({"status": "pass"}));

    for (name, status, reason) in [
        ("talkative", Value::Null, "too large"),
        ("confused", json!(200), "not a health report"),
        ("silent", Value::Null, "no answer in time"),
        ("absent", Value::Null, "connection refused"),
    ] {
        let body = find(name);
        assert_eq!(body["httpStatus"], status, "{body}");
        assert_eq!(body["report"], Value::Null);
        assert!(body["error"].as_str().unwrap().contains(reason), "{body}");
    }

    agent.stop().await;
    std::fs::remove_file(&socket).unwrap();
}

#[tokio::test]
async fn every_application_gets_a_heartbeat() {
    let server = MockServer::start().await;
    let heartbeat = format!("host = \"web-1\"\n{FAST_RELAY}");
    let agent = RunningAgent::start(&format!("http://{}", server.address), &heartbeat);

    let mut heartbeats = server.wait_for(HEARTBEAT, 2).await;
    heartbeats.sort_by(|one, other| one.authorization.cmp(&other.authorization));
    assert_eq!(heartbeats[0].authorization, "Bearer other-token");
    assert_eq!(heartbeats[1].authorization, "Bearer proof-token");
    assert_eq!(
        heartbeats[0].body,
        json!({
            "service": "Agent web-1",
            "kind": "agent",
            "expectedEverySeconds": 60,
            "release": env!("CARGO_PKG_VERSION"),
            "status": "ok",
            "summary": null,
        })
    );
    agent.stop().await;
}

fn check_config(server: &str, extra: &str) -> String {
    format!(
        "server = \"{server}\"\n{extra}\n[[applications]]\nname = \"shop\"\ntoken = \"{TOKEN}\"\n"
    )
}

#[tokio::test]
async fn check_explains_success_and_failure() {
    let server = MockServer::start().await;
    let service_url = start_service(200, r#"{"status":"pass"}"#.into()).await;
    let services = format!("\n[[services]]\nname = \"hub\"\nurl = \"{service_url}\"\n");
    let config = read_config(&check_config(
        &format!("http://{}", server.address),
        &services,
    ));
    let mut output = Vec::new();
    assert!(check(&config, &mut output).await.unwrap());
    let text = String::from_utf8(output).unwrap();
    assert!(text.contains("shop: the monitor accepts the token."));
    assert!(text.contains("hub: sent a health report with status 200."));

    server.reply_to_sign_in(Reply::new(401, r#"{"message":"Unknown token"}"#));
    let mut output = Vec::new();
    assert!(!check(&config, &mut output).await.unwrap());
    let text = String::from_utf8(output).unwrap();
    assert!(text.contains("shop: signing in failed, status 401, Unknown token."));
    assert!(!text.contains(TOKEN));
}

#[tokio::test]
async fn status_follows_the_local_socket() {
    let server = MockServer::start().await;
    let agent = RunningAgent::start(&format!("http://{}", server.address), FAST_RELAY);
    let config = read_config(&check_config(
        "http://127.0.0.1:9",
        &format!("[relay]\nlisten = \"0.0.0.0:{}\"", agent.address.port()),
    ));

    assert!(status(&config).await.is_ok());
    agent.stop().await;
    assert!(status(&config).await.is_err());
}

#[tokio::test]
async fn https_works_with_a_private_authority_only_when_it_is_trusted() {
    let certified = rcgen::generate_simple_self_signed(vec!["localhost".into()]).unwrap();
    let key = PrivateKeyDer::from(PrivatePkcs8KeyDer::from(
        certified.signing_key.serialize_der(),
    ));
    let provider = Arc::new(rustls::crypto::aws_lc_rs::default_provider());
    let configuration = ServerConfig::builder_with_provider(provider)
        .with_safe_default_protocol_versions()
        .unwrap()
        .with_no_client_auth()
        .with_single_cert(vec![certified.cert.der().clone()], key)
        .unwrap();
    let acceptor = TlsAcceptor::from(Arc::new(configuration));
    let listener = TcpListener::bind("127.0.0.1:0").await.unwrap();
    let server = MockServer::describe(listener.local_addr().unwrap(), "https");
    let serving = server.clone();
    tokio::spawn(async move {
        loop {
            let (stream, _) = listener.accept().await.unwrap();

            if let Ok(stream) = acceptor.accept(stream).await {
                tokio::spawn(serving.clone().serve(stream));
            }
        }
    });
    let ca_file = std::env::temp_dir().join(format!("monitor-agent-{}.pem", std::process::id()));
    std::fs::write(&ca_file, certified.cert.pem()).unwrap();
    let url = format!("https://localhost:{}", server.address.port());

    let mut output = Vec::new();
    let config = read_config(&check_config(&url, ""));
    assert!(!check(&config, &mut output).await.unwrap());
    let text = String::from_utf8(output).unwrap();
    assert!(text.contains("the secure connection failed"), "{text}");

    let trusted = format!("ca_file = \"{}\"\n{FAST_RELAY}", ca_file.display());
    let agent = RunningAgent::start(&url, &trusted);
    send(agent.address, TOKEN, r#"[{"n":1}]"#).await;
    let batches = server.wait_for_batches(1).await;
    assert_eq!(batches[0].body, json!({"records": [{"n": 1}]}));
    agent.stop().await;
    std::fs::remove_file(&ca_file).unwrap();
}
