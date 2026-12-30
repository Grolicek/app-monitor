mod support;

use std::time::Duration;

use monitor_agent::secret::Secret;
use serde_json::{Value, json};
use support::{
    FAST_RELAY, MockServer, OTHER_TOKEN, Reply, RunningAgent, TOKEN, exchange, frame, send, within,
};
use tokio::io::{AsyncReadExt, AsyncWriteExt};
use tokio::net::TcpStream;
use tokio::time::{Instant, sleep};

fn start(server: &MockServer) -> RunningAgent {
    RunningAgent::start(&format!("http://{}", server.address), FAST_RELAY)
}

#[test]
fn the_token_hash_matches_the_official_package() {
    let hash_made_by_php = *b"2072de7";

    assert_eq!(Secret::new(TOKEN.into()).hash(), hash_made_by_php);
}

#[tokio::test]
async fn recorded_messages_arrive_unchanged() {
    let fixture: Value = serde_json::from_str(include_str!(
        "../../server/tests/Fixtures/nightwatch-delivery.json"
    ))
    .unwrap();
    let records = fixture["records"].as_array().unwrap();
    let server = MockServer::start().await;
    let agent = start(&server);

    for records in records.chunks(3) {
        let payload = serde_json::to_string(records).unwrap();
        send(agent.address, TOKEN, &payload).await;
    }

    let batches = server.wait_for_batches(1).await;
    assert_eq!(batches[0].body, fixture);
    assert_eq!(batches[0].encoding.as_deref(), Some("gzip"));
    assert_eq!(batches[0].authorization, "Bearer session-of-proof-token");
    agent.stop().await;
}

#[tokio::test]
async fn applications_keep_their_records_apart() {
    let server = MockServer::start().await;
    let agent = start(&server);
    send(agent.address, TOKEN, r#"[{"n":1}]"#).await;
    send(agent.address, OTHER_TOKEN, r#"[{"n":2}]"#).await;
    send(agent.address, "unknown", r#"[{"n":3}]"#).await;

    let mut batches = server.wait_for_batches(2).await;
    batches.sort_by_key(|batch| batch.body.to_string());
    assert_eq!(batches[0].body, json!({"records": [{"n": 1}]}));
    assert_eq!(batches[0].authorization, "Bearer session-of-proof-token");
    assert_eq!(batches[1].body, json!({"records": [{"n": 2}]}));
    assert_eq!(batches[1].authorization, "Bearer session-of-other-token");
    agent.stop().await;
    assert_eq!(server.batches().len(), 2);
}

#[tokio::test]
async fn pings_and_empty_lists_are_answered_and_not_sent() {
    let server = MockServer::start().await;
    let agent = start(&server);

    for payload in ["PING", "[]", "nonsense"] {
        send(agent.address, TOKEN, payload).await;
    }

    agent.stop().await;
    assert!(server.batches().is_empty());
}

#[tokio::test]
async fn a_message_in_many_small_pieces_is_put_together() {
    let server = MockServer::start().await;
    let agent = start(&server);
    let mut stream = TcpStream::connect(agent.address).await.unwrap();
    stream.set_nodelay(true).unwrap();

    for byte in frame(TOKEN, r#"[{"n":1}]"#) {
        stream.write_all(&[byte]).await.unwrap();
        sleep(Duration::from_millis(1)).await;
    }

    let mut answer = Vec::new();
    within(stream.read_to_end(&mut answer)).await.unwrap();
    assert_eq!(answer, b"2:OK");
    agent.stop().await;
    assert_eq!(server.batches()[0].body, json!({"records": [{"n": 1}]}));
}

#[tokio::test]
async fn broken_frames_get_no_answer_and_do_no_harm() {
    let server = MockServer::start().await;
    let agent = start(&server);
    let mut incomplete = frame(TOKEN, r#"[{"n":1}]"#);
    incomplete.truncate(20);
    let messages: [&[u8]; 6] = [
        b"GET / HTTP/1.1\r\n\r\n",
        b":::::",
        b"9999999999:v1:abcdefg:[",
        b"9000000:v1:abcdefg:[",
        &[0xff; 5000],
        b"",
    ];

    for message in messages {
        assert!(exchange(agent.address, message).await.is_empty());
    }

    let mut stream = TcpStream::connect(agent.address).await.unwrap();
    stream.write_all(&incomplete).await.unwrap();
    stream.shutdown().await.unwrap();
    let mut answer = Vec::new();
    within(stream.read_to_end(&mut answer)).await.unwrap();
    assert!(answer.is_empty());

    send(agent.address, TOKEN, r#"[{"n":2}]"#).await;
    agent.stop().await;
    assert_eq!(server.batches()[0].body, json!({"records": [{"n": 2}]}));
}

#[tokio::test]
async fn silent_clients_lose_their_place() {
    let server = MockServer::start().await;
    let relay = format!("{FAST_RELAY}\nconnections = 4");
    let agent = RunningAgent::start(&format!("http://{}", server.address), &relay);
    let mut silent = Vec::new();

    for _ in 0..12 {
        silent.push(TcpStream::connect(agent.address).await.unwrap());
    }

    let started_at = Instant::now();
    drop(silent.split_off(4));
    send(agent.address, TOKEN, r#"[{"n":1}]"#).await;
    assert!(started_at.elapsed() < Duration::from_secs(8));
    agent.stop().await;
    assert_eq!(server.batches().len(), 1);
}

#[tokio::test]
async fn many_clients_at_once_lose_nothing() {
    let server = MockServer::start().await;
    let agent = start(&server);
    let address = agent.address;
    let clients: Vec<_> = (0..500)
        .map(|n| tokio::spawn(async move { send(address, TOKEN, &format!("[{n}]")).await }))
        .collect();

    for client in clients {
        within(client).await.unwrap();
    }

    agent.stop().await;
    let mut numbers: Vec<u64> = server
        .batches()
        .iter()
        .flat_map(|batch| batch.body["records"].as_array().unwrap().clone())
        .map(|number| number.as_u64().unwrap())
        .collect();
    numbers.sort_unstable();
    assert_eq!(numbers, (0..500).collect::<Vec<u64>>());
}

#[tokio::test]
async fn a_large_message_arrives_whole() {
    let server = MockServer::start().await;
    let agent = start(&server);
    let text = "x".repeat(7_000_000);
    send(agent.address, TOKEN, &format!("[\"{text}\"]")).await;

    let batches = server.wait_for_batches(1).await;
    assert_eq!(batches[0].body["records"][0], text);
    agent.stop().await;
}

#[tokio::test]
async fn stopping_sends_what_is_left() {
    let server = MockServer::start().await;
    let agent = RunningAgent::start(
        &format!("http://{}", server.address),
        "[relay]\nlisten = \"127.0.0.1:0\"\nbatch_seconds = 300",
    );
    send(agent.address, TOKEN, r#"[{"n":1}]"#).await;
    assert!(server.batches().is_empty());

    let started_at = Instant::now();
    agent.stop().await;
    assert!(started_at.elapsed() < Duration::from_secs(3));
    assert_eq!(server.batches().len(), 1);
}

#[tokio::test]
async fn stopping_does_not_wait_for_a_dead_server() {
    let agent = RunningAgent::start("http://127.0.0.1:9", FAST_RELAY);
    send(agent.address, TOKEN, r#"[{"n":1}]"#).await;

    let started_at = Instant::now();
    agent.stop().await;
    assert!(started_at.elapsed() < Duration::from_secs(7));
}

#[tokio::test]
async fn a_failed_batch_is_sent_again_after_the_wait_the_server_asks_for() {
    let server = MockServer::start().await;
    server.reply_to_ingest(Reply::new(429, "{}").with_header("retry-after", "2"));
    let agent = start(&server);
    send(agent.address, TOKEN, r#"[{"n":1}]"#).await;
    server.wait_for_batches(1).await;

    let started_at = Instant::now();
    let batches = server.wait_for_batches(2).await;
    assert!(started_at.elapsed() >= Duration::from_millis(1_800));
    assert_eq!(batches[0].body, batches[1].body);
    agent.stop().await;
}

#[tokio::test]
async fn a_refused_batch_is_not_sent_again() {
    let server = MockServer::start().await;
    server.reply_to_ingest(Reply::new(422, r#"{"message":"no"}"#));
    let agent = start(&server);
    send(agent.address, TOKEN, r#"[{"n":1}]"#).await;
    server.wait_for_batches(1).await;
    send(agent.address, TOKEN, r#"[{"n":2}]"#).await;

    let batches = server.wait_for_batches(2).await;
    assert_eq!(batches[1].body, json!({"records": [{"n": 2}]}));
    agent.stop().await;
}

#[tokio::test]
async fn a_batch_that_breaks_the_server_lets_the_others_pass() {
    let server = MockServer::start().await;
    server.refuse_batches_with(json!({"n": 1}), Reply::new(500, "{}"));
    let agent = start(&server);
    send(agent.address, TOKEN, r#"[{"n":1}]"#).await;
    server.wait_for_batches(1).await;
    send(agent.address, TOKEN, r#"[{"n":2}]"#).await;

    let batches = server.wait_for_batches(3).await;
    assert!(batches.iter().all(|batch| batch.body == batches[0].body));
    let batches = server.wait_for_batches(4).await;
    assert_eq!(batches[3].body, json!({"records": [{"n": 2}]}));
    agent.stop().await;
}

#[tokio::test]
async fn an_expired_session_is_renewed_without_loss() {
    let server = MockServer::start().await;
    server.reply_to_ingest(Reply::new(
        401,
        r#"{"message":"Sign in again","stop":true,"refresh_in":1}"#,
    ));
    let agent = start(&server);
    send(agent.address, TOKEN, r#"[{"n":1}]"#).await;

    let batches = server.wait_for_batches(2).await;
    assert_eq!(batches[0].body, batches[1].body);
    assert_eq!(server.received("/api/agent-auth").len(), 3);
    agent.stop().await;
}

#[tokio::test]
async fn a_stop_order_pauses_sending_and_keeps_the_records() {
    let server = MockServer::start().await;
    server.reply_to_ingest(Reply::new(
        429,
        r#"{"message":"Too many requests","stop":true,"refresh_in":3}"#,
    ));
    let agent = start(&server);
    send(agent.address, TOKEN, r#"[{"n":1}]"#).await;
    server.wait_for_batches(1).await;
    let started_at = Instant::now();
    send(agent.address, TOKEN, r#"[{"n":2}]"#).await;

    let batches = server.wait_for_batches(3).await;
    assert!(started_at.elapsed() >= Duration::from_millis(2_800));
    assert_eq!(batches[1].body, json!({"records": [{"n": 1}]}));
    assert_eq!(batches[2].body, json!({"records": [{"n": 2}]}));
    agent.stop().await;
}

#[tokio::test]
async fn a_stop_order_with_an_accepted_batch_does_not_repeat_it() {
    let server = MockServer::start().await;
    server.reply_to_ingest(Reply::new(200, r#"{"stop":true,"refresh_in":1}"#));
    let agent = start(&server);
    send(agent.address, TOKEN, r#"[{"n":1}]"#).await;
    server.wait_for_batches(1).await;
    send(agent.address, TOKEN, r#"[{"n":2}]"#).await;

    let batches = server.wait_for_batches(2).await;
    assert_eq!(batches[1].body, json!({"records": [{"n": 2}]}));
    agent.stop().await;
}

#[tokio::test]
async fn a_failed_sign_in_keeps_the_records() {
    let server = MockServer::start().await;
    let refusal = r#"{"message":"Try later","refresh_in":2}"#;
    server.reply_to_sign_in(Reply::new(503, refusal));
    server.reply_to_sign_in(Reply::new(503, refusal));
    let agent = start(&server);
    send(agent.address, TOKEN, r#"[{"n":1}]"#).await;
    sleep(Duration::from_millis(1_200)).await;
    assert!(server.batches().is_empty());

    let batches = server.wait_for_batches(1).await;
    assert_eq!(batches[0].body, json!({"records": [{"n": 1}]}));
    agent.stop().await;
}

#[tokio::test]
async fn the_session_is_refreshed_on_time() {
    let server = MockServer::start().await;
    let session = json!({
        "token": "short",
        "expires_in": 60,
        "refresh_in": 1,
        "ingest_url": format!("http://{}/api/ingest/nightwatch", server.address),
    });
    server.reply_to_sign_in(Reply::new(200, &session.to_string()));
    server.reply_to_sign_in(Reply::new(200, &session.to_string()));
    let agent = start(&server);

    server.wait_for("/api/agent-auth", 4).await;
    agent.stop().await;
}

fn state_folder(name: &str) -> std::path::PathBuf {
    let folder =
        std::env::temp_dir().join(format!("monitor-agent-state-{name}-{}", std::process::id()));
    let _ = std::fs::remove_dir_all(&folder);

    folder
}

fn files_in(folder: &std::path::Path) -> Vec<std::path::PathBuf> {
    std::fs::read_dir(folder)
        .unwrap()
        .map(|entry| entry.unwrap().path())
        .collect()
}

fn keeping_agent(server: &str, folder: &std::path::Path) -> RunningAgent {
    RunningAgent::start(server, &format!("state_folder = {folder:?}\n{FAST_RELAY}"))
}

#[tokio::test]
async fn unsent_records_survive_a_restart_and_arrive_once() {
    use std::os::unix::fs::PermissionsExt;

    let folder = state_folder("restart");
    let agent = keeping_agent("http://127.0.0.1:1", &folder);
    send(agent.address, TOKEN, r#"[{"n":1}]"#).await;
    send(agent.address, OTHER_TOKEN, r#"[{"n":2}]"#).await;
    agent.stop().await;
    let files = files_in(&folder);
    assert_eq!(files.len(), 2);

    for file in &files {
        let mode = file.metadata().unwrap().permissions().mode();
        assert_eq!(mode & 0o777, 0o600);
    }

    let still_away = keeping_agent("http://127.0.0.1:1", &folder);
    still_away.stop().await;
    assert_eq!(files_in(&folder).len(), 2);

    let server = MockServer::start().await;
    let agent = keeping_agent(&format!("http://{}", server.address), &folder);
    let mut batches = server.wait_for_batches(2).await;
    batches.sort_by_key(|batch| batch.body.to_string());
    assert_eq!(batches[0].body, json!({"records": [{"n": 1}]}));
    assert_eq!(batches[1].authorization, "Bearer session-of-other-token");
    agent.stop().await;
    assert!(files_in(&folder).is_empty());
    assert_eq!(server.batches().len(), 2);
    std::fs::remove_dir_all(folder).unwrap();
}

#[tokio::test]
async fn a_broken_state_folder_does_not_stop_the_agent() {
    let folder = state_folder("broken");
    std::fs::create_dir_all(&folder).unwrap();
    let hash = String::from_utf8(Secret::new(TOKEN.into()).hash().to_vec()).unwrap();
    std::fs::write(folder.join(format!("{hash}-1-1-3.batch")), "no gzip").unwrap();
    std::fs::write(folder.join(format!("{hash}-nonsense.batch")), "").unwrap();
    let server = MockServer::start().await;
    let address = format!("http://{}", server.address);

    for state in [
        folder.clone(),
        folder.join(format!("{hash}-nonsense.batch")),
    ] {
        let agent = keeping_agent(&address, &state);
        send(agent.address, TOKEN, r#"[{"n":1}]"#).await;
        agent.stop().await;
    }

    assert_eq!(server.batches().len(), 2);
    std::fs::remove_dir_all(folder).unwrap();
}
