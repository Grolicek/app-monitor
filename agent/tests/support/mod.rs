#![allow(dead_code)]

use std::collections::VecDeque;
use std::future::Future;
use std::io::Read;
use std::net::SocketAddr;
use std::sync::{Arc, Mutex};
use std::time::Duration;

use bytes::Bytes;
use flate2::read::GzDecoder;
use http_body_util::{BodyExt, Full};
use hyper::body::Incoming;
use hyper::server::conn::http1;
use hyper::service::service_fn;
use hyper::{Request, Response};
use hyper_util::rt::TokioIo;
use monitor_agent::agent::Agent;
use monitor_agent::config::Config;
use monitor_agent::secret::Secret;
use serde_json::Value;
use tokio::io::{AsyncRead, AsyncReadExt, AsyncWrite, AsyncWriteExt};
use tokio::net::{TcpListener, TcpStream};
use tokio::sync::oneshot;
use tokio::task::JoinHandle;
use tokio::time::{sleep, timeout};

pub const TOKEN: &str = "proof-token";
pub const OTHER_TOKEN: &str = "other-token";

const PATIENCE: Duration = Duration::from_secs(15);

#[derive(Clone, Debug)]
pub struct Received {
    pub path: String,
    pub authorization: String,
    pub encoding: Option<String>,
    pub body: Value,
}

#[derive(Clone)]
pub struct Reply {
    pub status: u16,
    pub headers: Vec<(&'static str, String)>,
    pub body: String,
}

impl Reply {
    pub fn new(status: u16, body: &str) -> Self {
        Self {
            status,
            headers: Vec::new(),
            body: body.to_owned(),
        }
    }

    pub fn with_header(mut self, name: &'static str, value: &str) -> Self {
        self.headers.push((name, value.to_owned()));
        self
    }
}

#[derive(Default)]
struct State {
    received: Vec<Received>,
    sign_in_replies: VecDeque<Reply>,
    ingest_replies: VecDeque<Reply>,
    poison: Option<(Value, Reply)>,
    ingest_url: String,
}

#[derive(Clone)]
pub struct MockServer {
    state: Arc<Mutex<State>>,
    pub address: SocketAddr,
}

impl MockServer {
    pub async fn start() -> Self {
        let listener = TcpListener::bind("127.0.0.1:0").await.unwrap();
        let server = Self::describe(listener.local_addr().unwrap(), "http");
        let serving = server.clone();
        tokio::spawn(async move {
            loop {
                let (stream, _) = listener.accept().await.unwrap();
                tokio::spawn(serving.clone().serve(stream));
            }
        });

        server
    }

    pub fn describe(address: SocketAddr, scheme: &str) -> Self {
        let state = State {
            ingest_url: format!(
                "{scheme}://localhost:{}/api/ingest/nightwatch",
                address.port()
            ),
            ..State::default()
        };

        Self {
            state: Arc::new(Mutex::new(state)),
            address,
        }
    }

    pub async fn serve(self, stream: impl AsyncRead + AsyncWrite + Unpin) {
        let answer = service_fn(|request| {
            let server = self.clone();
            async move { server.answer(request).await }
        });
        let _ = http1::Builder::new()
            .serve_connection(TokioIo::new(stream), answer)
            .await;
    }

    async fn answer(
        &self,
        request: Request<Incoming>,
    ) -> Result<Response<Full<Bytes>>, hyper::Error> {
        let (head, body) = request.into_parts();
        let body = body.collect().await?.to_bytes();
        let header = |name: &str| {
            head.headers
                .get(name)
                .map(|value| value.to_str().unwrap().to_owned())
        };
        let encoding = header("content-encoding");
        let text = if encoding.as_deref() == Some("gzip") {
            let mut text = Vec::new();
            GzDecoder::new(&body[..]).read_to_end(&mut text).unwrap();
            text
        } else {
            body.to_vec()
        };
        let received = Received {
            path: head.uri.path().to_owned(),
            authorization: header("authorization").unwrap_or_default(),
            encoding,
            body: serde_json::from_slice(&text).unwrap_or(Value::Null),
        };
        let reply = self.next_reply(&received);
        self.state.lock().unwrap().received.push(received);

        let mut response = Response::builder().status(reply.status);
        for (name, value) in reply.headers {
            response = response.header(name, value);
        }

        Ok(response.body(Full::new(reply.body.into())).unwrap())
    }

    fn next_reply(&self, received: &Received) -> Reply {
        let mut state = self.state.lock().unwrap();

        if received.path != "/api/agent-auth" {
            let reply = (received.path == "/api/ingest/nightwatch")
                .then(|| state.ingest_replies.pop_front())
                .flatten();

            if let Some((record, refusal)) = &state.poison
                && received.body["records"]
                    .as_array()
                    .is_some_and(|records| records.contains(record))
            {
                return refusal.clone();
            }

            return reply.unwrap_or_else(|| Reply::new(202, "{}"));
        }

        if let Some(reply) = state.sign_in_replies.pop_front() {
            return reply;
        }

        let token = received.authorization.replace("Bearer ", "session-of-");
        let body = serde_json::json!({
            "token": token,
            "expires_in": 3600,
            "refresh_in": 3000,
            "ingest_url": state.ingest_url,
        });

        Reply::new(200, &body.to_string())
    }

    pub fn reply_to_sign_in(&self, reply: Reply) {
        self.state.lock().unwrap().sign_in_replies.push_back(reply);
    }

    pub fn reply_to_ingest(&self, reply: Reply) {
        self.state.lock().unwrap().ingest_replies.push_back(reply);
    }

    pub fn refuse_batches_with(&self, record: Value, reply: Reply) {
        self.state.lock().unwrap().poison = Some((record, reply));
    }

    pub fn received(&self, path: &str) -> Vec<Received> {
        self.state
            .lock()
            .unwrap()
            .received
            .iter()
            .filter(|received| received.path == path)
            .cloned()
            .collect()
    }

    pub fn batches(&self) -> Vec<Received> {
        self.received("/api/ingest/nightwatch")
    }

    pub async fn wait_for(&self, path: &str, count: usize) -> Vec<Received> {
        eventually(|| {
            let received = self.received(path);
            (received.len() >= count).then_some(received)
        })
        .await
    }

    pub async fn wait_for_batches(&self, count: usize) -> Vec<Received> {
        self.wait_for("/api/ingest/nightwatch", count).await
    }
}

pub async fn eventually<T>(mut find: impl FnMut() -> Option<T>) -> T {
    let searching = async {
        loop {
            if let Some(found) = find() {
                return found;
            }

            sleep(Duration::from_millis(20)).await;
        }
    };

    timeout(PATIENCE, searching).await.expect("nothing arrived")
}

pub struct RunningAgent {
    pub address: SocketAddr,
    stop: Option<oneshot::Sender<()>>,
    task: JoinHandle<()>,
}

impl RunningAgent {
    pub fn start(server: &str, extra: &str) -> Self {
        let text = format!(
            r#"
server = "{server}"
log = "debug"
{extra}

[[applications]]
name = "first"
token = "{TOKEN}"

[[applications]]
name = "second"
token = "{OTHER_TOKEN}"
"#
        );
        let agent = Agent::prepare(read_config(&text)).unwrap();
        let address = agent.local_address().unwrap();
        let (stop, stopped) = oneshot::channel::<()>();
        let task = tokio::spawn(agent.run(async move {
            let _ = stopped.await;
        }));

        Self {
            address,
            stop: Some(stop),
            task,
        }
    }

    pub async fn stop(mut self) {
        self.stop.take().unwrap().send(()).unwrap();
        timeout(PATIENCE, self.task).await.unwrap().unwrap();
    }
}

pub const FAST_RELAY: &str = "[relay]\nlisten = \"127.0.0.1:0\"\nbatch_seconds = 1";

pub fn read_config(text: &str) -> Config {
    let directory = std::env::temp_dir().join(format!(
        "monitor-agent-{}-{:?}",
        std::process::id(),
        std::thread::current().id()
    ));
    std::fs::create_dir_all(&directory).unwrap();
    let path = directory.join("config.toml");
    std::fs::write(&path, text).unwrap();
    let config = Config::load(Some(&path), &|_| None).unwrap();
    std::fs::remove_dir_all(&directory).unwrap();

    config
}

pub fn frame(token: &str, payload: &str) -> Vec<u8> {
    let hash = String::from_utf8(Secret::new(token.into()).hash().to_vec()).unwrap();
    let content = format!("v1:{hash}:{payload}");

    format!("{}:{content}", content.len()).into_bytes()
}

pub async fn exchange(address: SocketAddr, message: &[u8]) -> Vec<u8> {
    let mut stream = TcpStream::connect(address).await.unwrap();
    let _ = stream.write_all(message).await;
    let mut answer = Vec::new();
    let _ = within(stream.read_to_end(&mut answer)).await;

    answer
}

pub async fn send(address: SocketAddr, token: &str, payload: &str) {
    assert_eq!(exchange(address, &frame(token, payload)).await, b"2:OK");
}

pub async fn within<T>(work: impl Future<Output = T>) -> T {
    timeout(PATIENCE, work).await.expect("it took too long")
}
