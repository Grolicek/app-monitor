use std::sync::Arc;
use std::time::Duration;

use tokio::io::{AsyncReadExt, AsyncWriteExt};
use tokio::net::{TcpListener, TcpStream};
use tokio::sync::{OwnedSemaphorePermit, Semaphore, SemaphorePermit};
use tokio::time::{sleep, timeout};

use crate::buffers::Buffers;
use crate::frame::{ACKNOWLEDGEMENT, Header, PING, array_content, parse_header};
use crate::log::Throttle;
use crate::secret::TokenHash;

const MESSAGE_TIME_LIMIT: Duration = Duration::from_secs(5);
const ANSWER_TIME_LIMIT: Duration = Duration::from_secs(2);
const PAUSE_AFTER_ACCEPT_FAILURE: Duration = Duration::from_millis(100);
const FIRST_READ_BYTES: usize = 2 * 1024;
const LARGEST_GROWTH_BYTES: usize = 1024 * 1024;

pub struct Relay {
    pub token_hashes: Vec<TokenHash>,
    pub buffers: Arc<Buffers>,
    message_bytes: usize,
    reading_bytes: Semaphore,
    connections: Arc<Semaphore>,
    connection_limit: usize,
    warnings: Warnings,
}

#[derive(Default)]
struct Warnings {
    accept: Throttle,
    broken: Throttle,
    too_large: Throttle,
    slow: Throttle,
    unknown_token: Throttle,
    unknown_version: Throttle,
    not_an_array: Throttle,
    full: Throttle,
    compression: Throttle,
}

struct Message<'a> {
    header: Header,
    bytes: Vec<u8>,
    _reservation: SemaphorePermit<'a>,
}

enum Rejection {
    Closed,
    Broken,
    TooLarge,
}

impl Relay {
    pub fn new(
        token_hashes: Vec<TokenHash>,
        buffers: Arc<Buffers>,
        message_bytes: usize,
        connection_limit: usize,
    ) -> Self {
        Self {
            token_hashes,
            buffers,
            message_bytes,
            reading_bytes: Semaphore::new(message_bytes),
            connections: Arc::new(Semaphore::new(connection_limit)),
            connection_limit,
            warnings: Warnings::default(),
        }
    }

    pub async fn serve(self: Arc<Self>, listener: TcpListener) {
        loop {
            let Ok(slot) = self.connections.clone().acquire_owned().await else {
                return;
            };

            match listener.accept().await {
                Ok((stream, _)) => {
                    tokio::spawn(self.clone().handle(stream, slot));
                }
                Err(error) => {
                    self.warnings.accept.warning(format_args!(
                        "A local connection could not be accepted, {}",
                        error.kind()
                    ));
                    sleep(PAUSE_AFTER_ACCEPT_FAILURE).await;
                }
            }
        }
    }

    /// Waits until every accepted message is stored.
    pub async fn finish(&self) {
        let all = u32::try_from(self.connection_limit).unwrap_or(u32::MAX);
        let _ = self.connections.acquire_many(all).await;
    }

    async fn handle(self: Arc<Self>, mut stream: TcpStream, _slot: OwnedSemaphorePermit) {
        let message = match timeout(MESSAGE_TIME_LIMIT, self.receive(&mut stream)).await {
            Ok(Ok(message)) => message,
            Ok(Err(rejection)) => {
                self.warn_about(&rejection);
                return;
            }
            Err(_) => {
                self.warnings
                    .slow
                    .warning("A local message did not arrive in time");
                return;
            }
        };

        let answering = async {
            stream.write_all(ACKNOWLEDGEMENT).await?;
            stream.shutdown().await
        };
        let _ = timeout(ANSWER_TIME_LIMIT, answering).await;
        drop(stream);

        self.store(&message);
    }

    async fn receive(&self, stream: &mut TcpStream) -> Result<Message<'_>, Rejection> {
        let mut bytes = Vec::with_capacity(FIRST_READ_BYTES);
        let header = loop {
            let count = stream
                .read_buf(&mut bytes)
                .await
                .map_err(|_| Rejection::Closed)?;

            if count == 0 && bytes.is_empty() {
                return Err(Rejection::Closed);
            }

            if count == 0 {
                return Err(Rejection::Broken);
            }

            if let Some(header) = parse_header(&bytes).map_err(|_| Rejection::Broken)? {
                break header;
            }
        };

        if header.payload_length > self.message_bytes {
            return Err(Rejection::TooLarge);
        }

        let reserved = u32::try_from(header.payload_length).map_err(|_| Rejection::TooLarge)?;
        let reservation = self
            .reading_bytes
            .acquire_many(reserved)
            .await
            .map_err(|_| Rejection::Closed)?;
        let complete_length = header.payload_start + header.payload_length;
        read_until(stream, &mut bytes, complete_length).await?;

        Ok(Message {
            header,
            bytes,
            _reservation: reservation,
        })
    }

    fn store(&self, message: &Message<'_>) {
        let start = message.header.payload_start;
        let payload = message
            .bytes
            .get(start..start + message.header.payload_length)
            .unwrap_or_default();

        if !message.header.version_is_known {
            self.warnings
                .unknown_version
                .warning("A local message uses an unknown protocol version, update the agent");
            return;
        }

        let application = message
            .header
            .token_hash
            .and_then(|hash| self.token_hashes.iter().position(|known| *known == hash));
        let Some(application) = application else {
            self.warnings
                .unknown_token
                .warning("A local message uses a token that is not configured here");
            return;
        };

        if payload == PING {
            return;
        }

        let Some(records) = array_content(payload) else {
            self.warnings
                .not_an_array
                .warning("A local message is not a list of records");
            return;
        };

        if records.is_empty() {
            return;
        }

        match self.buffers.append(application, records) {
            Ok(0) => {}
            Ok(dropped) => self.warnings.full.warning(format_args!(
                "The buffer is full, the oldest {dropped} messages were dropped"
            )),
            Err(_) => self
                .warnings
                .compression
                .warning("A batch could not be compressed and was dropped"),
        }
    }

    fn warn_about(&self, rejection: &Rejection) {
        match rejection {
            Rejection::Closed => {}
            Rejection::Broken => self
                .warnings
                .broken
                .warning("A local message was broken or incomplete"),
            Rejection::TooLarge => self
                .warnings
                .too_large
                .warning("A local message was larger than allowed"),
        }
    }
}

async fn read_until(
    stream: &mut TcpStream,
    bytes: &mut Vec<u8>,
    length: usize,
) -> Result<(), Rejection> {
    while bytes.len() < length {
        let missing = length - bytes.len();

        if bytes.len() == bytes.capacity() {
            bytes.reserve_exact(missing.min(bytes.len()).min(LARGEST_GROWTH_BYTES));
        }

        let limit = u64::try_from(missing).unwrap_or(u64::MAX);
        let count = (&mut *stream)
            .take(limit)
            .read_buf(bytes)
            .await
            .map_err(|_| Rejection::Broken)?;

        if count == 0 {
            return Err(Rejection::Broken);
        }
    }

    Ok(())
}
