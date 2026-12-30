use std::fmt;
use std::path::{Path, PathBuf};
use std::sync::{Arc, LazyLock};
use std::time::{Duration, SystemTime};

use bytes::{Bytes, BytesMut};
use http_body_util::{BodyExt, Full};
use hyper::body::Incoming;
use hyper::client::conn::http1;
use hyper::header::{HOST, HeaderMap, HeaderName, HeaderValue, RETRY_AFTER, USER_AGENT};
use hyper::http::uri::PathAndQuery;
use hyper::{Method, Request, Response, Uri};
use hyper_util::rt::TokioIo;
use rustls::pki_types::pem::PemObject;
use rustls::pki_types::{CertificateDer, ServerName};
use rustls::{ClientConfig, RootCertStore};
use tokio::io::{AsyncRead, AsyncWrite};
use tokio::net::TcpStream;
use tokio::task::JoinHandle;
use tokio::time::timeout;
use tokio_rustls::TlsConnector;

use crate::retry::parse_retry_after;

const CONNECT_TIMEOUT: Duration = Duration::from_secs(5);
const HEAD_BUFFER_BYTES: usize = 32 * 1024;
static USER_AGENT_VALUE: LazyLock<HeaderValue> = LazyLock::new(|| {
    HeaderValue::from_str(&format!("monitor-agent/{}", crate::VERSION))
        .unwrap_or(HeaderValue::from_static("monitor-agent"))
});

/// An HTTP address checked once, so a request cannot fail on its form.
#[derive(Clone, Debug)]
pub struct Address {
    is_secure: bool,
    host: String,
    port: u16,
    authority: HeaderValue,
    path: PathAndQuery,
}

impl Address {
    pub fn parse(text: &str) -> Result<Self, &'static str> {
        let uri: Uri = text.parse().map_err(|_| "it is not a valid address")?;
        let is_secure = match uri.scheme_str() {
            Some("https") => true,
            Some("http") => false,
            _ => return Err("it must start with https:// or http://"),
        };
        let authority = uri.authority().ok_or("the host is missing")?;

        if authority.as_str().contains('@') {
            return Err("it must not contain a user name or password");
        }

        let host = authority
            .host()
            .trim_start_matches('[')
            .trim_end_matches(']')
            .to_owned();

        if host.is_empty() {
            return Err("the host is missing");
        }

        let default_port = if is_secure { 443 } else { 80 };

        Ok(Self {
            is_secure,
            host,
            port: authority.port_u16().unwrap_or(default_port),
            authority: HeaderValue::from_str(authority.as_str())
                .map_err(|_| "the host is not valid")?,
            path: uri
                .path_and_query()
                .cloned()
                .unwrap_or_else(|| PathAndQuery::from_static("/")),
        })
    }

    pub fn is_secure(&self) -> bool {
        self.is_secure
    }

    pub fn host(&self) -> &str {
        &self.host
    }

    /// Puts a path of the monitor behind the path of this address.
    pub fn join(&self, path: &'static str) -> Self {
        let prefix = self.path.path().trim_end_matches('/');
        let joined = PathAndQuery::try_from(format!("{prefix}{path}"))
            .unwrap_or_else(|_| PathAndQuery::from_static(path));

        Self {
            path: joined,
            ..self.clone()
        }
    }
}

#[derive(Debug)]
pub enum Failure {
    UnknownHost,
    Connect(std::io::ErrorKind),
    Certificate(String),
    Timeout,
    TooLarge,
    Protocol,
}

impl fmt::Display for Failure {
    fn fmt(&self, formatter: &mut fmt::Formatter<'_>) -> fmt::Result {
        match self {
            Self::UnknownHost => formatter.write_str("the host name was not found"),
            Self::Connect(kind) => write!(formatter, "the connection failed, {kind}"),
            Self::Certificate(reason) => {
                write!(formatter, "the secure connection failed, {reason}")
            }
            Self::Timeout => formatter.write_str("no answer in time"),
            Self::TooLarge => formatter.write_str("the answer is too large"),
            Self::Protocol => formatter.write_str("the answer is not valid HTTP"),
        }
    }
}

pub struct Answer {
    pub status: u16,
    pub retry_after: Option<Duration>,
    pub body: Bytes,
}

pub struct Outgoing<'a> {
    pub method: Method,
    pub address: &'a Address,
    pub socket: Option<&'a PathBuf>,
    pub headers: HeaderMap,
    pub body: Bytes,
    pub time_limit: Duration,
    pub answer_limit: usize,
}

trait Connection: AsyncRead + AsyncWrite + Send + Unpin {}

impl<T: AsyncRead + AsyncWrite + Send + Unpin> Connection for T {}

struct Driver(JoinHandle<()>);

impl Drop for Driver {
    fn drop(&mut self) {
        self.0.abort();
    }
}

pub struct Client {
    tls: TlsConnector,
}

impl Client {
    pub fn new(ca_file: Option<&Path>) -> Result<Self, String> {
        let mut roots = RootCertStore {
            roots: webpki_roots::TLS_SERVER_ROOTS.to_vec(),
        };

        if let Some(path) = ca_file {
            add_authorities(&mut roots, path)
                .map_err(|reason| format!("The file {} {reason}", path.display()))?;
        }

        let provider = Arc::new(rustls::crypto::aws_lc_rs::default_provider());
        let configuration = ClientConfig::builder_with_provider(provider)
            .with_safe_default_protocol_versions()
            .map_err(|_| "The TLS library could not start".to_owned())?
            .with_root_certificates(roots)
            .with_no_client_auth();

        Ok(Self {
            tls: TlsConnector::from(Arc::new(configuration)),
        })
    }

    pub async fn send(&self, outgoing: Outgoing<'_>) -> Result<Answer, Failure> {
        let time_limit = outgoing.time_limit;

        timeout(time_limit, self.exchange(outgoing))
            .await
            .unwrap_or(Err(Failure::Timeout))
    }

    async fn exchange(&self, outgoing: Outgoing<'_>) -> Result<Answer, Failure> {
        let connecting = self.connect(outgoing.address, outgoing.socket);
        let connection = timeout(CONNECT_TIMEOUT, connecting)
            .await
            .unwrap_or(Err(Failure::Timeout))?;

        let (mut sender, driver) = http1::Builder::new()
            .max_buf_size(HEAD_BUFFER_BYTES)
            .handshake(TokioIo::new(connection))
            .await
            .map_err(|_| Failure::Protocol)?;
        let _driver = Driver(tokio::spawn(async move {
            let _ = driver.await;
        }));

        let answer_limit = outgoing.answer_limit;
        let request = build_request(outgoing)?;
        let response = sender
            .send_request(request)
            .await
            .map_err(|_| Failure::Protocol)?;

        read_answer(response, answer_limit).await
    }

    async fn connect(
        &self,
        address: &Address,
        socket: Option<&PathBuf>,
    ) -> Result<Box<dyn Connection>, Failure> {
        if let Some(path) = socket {
            return connect_to_socket(path).await;
        }

        let stream = connect_to_host(&address.host, address.port).await?;

        if !address.is_secure {
            return Ok(Box::new(stream));
        }

        let name = ServerName::try_from(address.host.clone())
            .map_err(|_| Failure::Certificate("the host name is not valid".into()))?;
        let secured = self
            .tls
            .connect(name, stream)
            .await
            .map_err(|error| Failure::Certificate(error.to_string()))?;

        Ok(Box::new(secured))
    }
}

fn add_authorities(roots: &mut RootCertStore, path: &Path) -> Result<(), &'static str> {
    let certificates =
        CertificateDer::pem_file_iter(path).map_err(|_| "with the certificates cannot be read")?;
    let mut added = 0;

    for certificate in certificates {
        let certificate = certificate.map_err(|_| "is not a valid PEM file")?;
        roots
            .add(certificate)
            .map_err(|_| "holds a certificate that cannot be used")?;
        added += 1;
    }

    if added == 0 {
        return Err("holds no certificate");
    }

    Ok(())
}

async fn connect_to_host(host: &str, port: u16) -> Result<TcpStream, Failure> {
    let addresses = tokio::net::lookup_host((host, port))
        .await
        .map_err(|_| Failure::UnknownHost)?;
    let mut failure = Failure::UnknownHost;

    for address in addresses {
        match TcpStream::connect(address).await {
            Ok(stream) => {
                let _ = stream.set_nodelay(true);
                return Ok(stream);
            }
            Err(error) => failure = Failure::Connect(error.kind()),
        }
    }

    Err(failure)
}

#[cfg(unix)]
async fn connect_to_socket(path: &Path) -> Result<Box<dyn Connection>, Failure> {
    let stream = tokio::net::UnixStream::connect(path)
        .await
        .map_err(|error| Failure::Connect(error.kind()))?;

    Ok(Box::new(stream))
}

#[cfg(not(unix))]
async fn connect_to_socket(_: &Path) -> Result<Box<dyn Connection>, Failure> {
    Err(Failure::Connect(std::io::ErrorKind::Unsupported))
}

fn build_request(outgoing: Outgoing<'_>) -> Result<Request<Full<Bytes>>, Failure> {
    let mut request = Request::builder()
        .method(outgoing.method)
        .uri(Uri::from(outgoing.address.path.clone()))
        .body(Full::new(outgoing.body))
        .map_err(|_| Failure::Protocol)?;
    let headers = request.headers_mut();
    *headers = outgoing.headers;
    headers.insert(HOST, outgoing.address.authority.clone());
    headers.insert(USER_AGENT, USER_AGENT_VALUE.clone());
    headers.insert(
        HeaderName::from_static("connection"),
        HeaderValue::from_static("close"),
    );

    Ok(request)
}

async fn read_answer(response: Response<Incoming>, limit: usize) -> Result<Answer, Failure> {
    let status = response.status().as_u16();
    let retry_after = response
        .headers()
        .get(RETRY_AFTER)
        .and_then(|value| value.to_str().ok())
        .and_then(|value| parse_retry_after(value, SystemTime::now()));
    let mut stream = response.into_body();
    let mut body = BytesMut::new();

    while let Some(frame) = stream.frame().await {
        let frame = frame.map_err(|_| Failure::Protocol)?;

        if let Ok(data) = frame.into_data() {
            if body.len() + data.len() > limit {
                return Err(Failure::TooLarge);
            }

            body.extend_from_slice(&data);
        }
    }

    Ok(Answer {
        status,
        retry_after,
        body: body.freeze(),
    })
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn addresses_are_checked() {
        for text in [
            "example.com",
            "ftp://a",
            "https://",
            "https://a:b@c",
            "",
            "http:///x",
        ] {
            assert!(Address::parse(text).is_err(), "{text}");
        }
    }

    #[test]
    fn a_path_prefix_is_kept() {
        let address = Address::parse("https://example.com/monitor/").unwrap();

        assert_eq!(address.port, 443);
        assert_eq!(
            address.join("/api/agent-auth").path,
            "/monitor/api/agent-auth"
        );
    }

    #[test]
    fn an_ipv6_host_loses_its_brackets() {
        let address = Address::parse("http://[::1]:8080/healthz").unwrap();

        assert_eq!(address.host, "::1");
        assert_eq!(address.port, 8080);
    }
}
