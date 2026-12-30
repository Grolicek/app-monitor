use std::net::{Ipv4Addr, Ipv6Addr, SocketAddr};
use std::time::Duration;

use tokio::io::{AsyncReadExt, AsyncWriteExt};
use tokio::net::TcpStream;
use tokio::time::timeout;

use crate::config::Config;
use crate::frame::{ACKNOWLEDGEMENT, ping};
use crate::secret::TokenHash;

const TIME_LIMIT: Duration = Duration::from_secs(2);

/// Pings the local socket and answers in plain words.
pub async fn status(config: &Config) -> Result<String, String> {
    let Some(relay) = &config.relay else {
        return Ok("The record relay is turned off, so there is no socket to ask".into());
    };
    let token_hash = config
        .applications
        .first()
        .map(|application| application.token.hash())
        .unwrap_or_default();
    let address = reachable(relay.listen);
    let is_answering = timeout(TIME_LIMIT, answers(address, token_hash))
        .await
        .unwrap_or(false);

    if is_answering {
        Ok(format!("The agent answers on {address}"))
    } else {
        Err(format!("The agent does not answer on {address}"))
    }
}

fn reachable(listen: SocketAddr) -> SocketAddr {
    if !listen.ip().is_unspecified() {
        return listen;
    }

    if listen.is_ipv4() {
        (Ipv4Addr::LOCALHOST, listen.port()).into()
    } else {
        (Ipv6Addr::LOCALHOST, listen.port()).into()
    }
}

async fn answers(address: SocketAddr, token_hash: TokenHash) -> bool {
    let Ok(mut stream) = TcpStream::connect(address).await else {
        return false;
    };

    if stream.write_all(&ping(token_hash)).await.is_err() {
        return false;
    }

    let mut answer = [0; ACKNOWLEDGEMENT.len()];

    stream.read_exact(&mut answer).await.is_ok() && answer == ACKNOWLEDGEMENT
}
