use std::future::Future;
use std::net::SocketAddr;
use std::sync::Arc;
use std::time::Duration;

use tokio::net::{TcpListener, TcpSocket};
use tokio::sync::watch;
use tokio::task::JoinSet;
use tokio::time::timeout;

use crate::api::Api;
use crate::buffers::{BATCH_BYTES, Buffers};
use crate::config::{self, Config};
use crate::http::Client;
use crate::log;
use crate::probe::{send_heartbeats, watch_service};
use crate::relay::Relay;
use crate::sender::Sender;

const LISTEN_BACKLOG: u32 = 1024;
const READING_GRACE: Duration = Duration::from_secs(1);
const SENDING_GRACE: Duration = Duration::from_secs(5);

struct LocalRelay {
    listener: TcpListener,
    relay: Arc<Relay>,
}

/// The whole program, ready to run once its local socket is open.
pub struct Agent {
    config: Config,
    client: Arc<Client>,
    apis: Vec<Arc<Api>>,
    buffers: Arc<Buffers>,
    local: Option<LocalRelay>,
}

impl Agent {
    pub fn prepare(config: Config) -> Result<Self, String> {
        let client = Arc::new(Client::new(config.ca_file.as_deref())?);
        let apis = connect_applications(&config, &client)?;
        let (buffer_bytes, batch_age) =
            config.relay.as_ref().map_or((0, Duration::ZERO), |relay| {
                (relay.buffer_bytes, relay.batch_age)
            });
        let buffers = Arc::new(Buffers::new(
            apis.len(),
            buffer_bytes,
            BATCH_BYTES,
            batch_age,
        ));
        let local = match &config.relay {
            Some(relay) => Some(open_relay(relay, &config, buffers.clone())?),
            None => None,
        };

        Ok(Self {
            config,
            client,
            apis,
            buffers,
            local,
        })
    }

    pub fn local_address(&self) -> Option<SocketAddr> {
        self.local.as_ref()?.listener.local_addr().ok()
    }

    pub async fn run(self, shutdown: impl Future<Output = ()>) {
        self.announce();

        let (stop_sending, sending_stopped) = watch::channel(false);
        let mut background = JoinSet::new();
        let mut senders = JoinSet::new();

        for (index, (api, application)) in
            self.apis.iter().zip(&self.config.applications).enumerate()
        {
            background.spawn(send_heartbeats(
                api.clone(),
                self.config.heartbeat.clone(),
                application.name.clone(),
                index,
                self.buffers.clone(),
            ));

            if self.local.is_some() {
                let sender = Sender::new(
                    application.name.clone(),
                    index,
                    api.clone(),
                    self.buffers.clone(),
                );
                senders.spawn(sender.run(sending_stopped.clone()));
            }
        }

        for service in self.config.services {
            if let Some(api) = self.apis.get(service.application) {
                background.spawn(watch_service(self.client.clone(), api.clone(), service));
            }
        }

        let relay = self.local.map(|local| {
            background.spawn(local.relay.clone().serve(local.listener));
            local.relay
        });

        shutdown.await;
        log::info("Stopping");
        background.shutdown().await;

        if let Some(relay) = relay {
            let _ = timeout(READING_GRACE, relay.finish()).await;
        }

        let _ = stop_sending.send(true);
        let finishing = async { while senders.join_next().await.is_some() {} };
        let _ = timeout(SENDING_GRACE, finishing).await;
        report_leftovers(self.buffers.waiting_messages());
    }

    fn announce(&self) {
        let relay = match self.local_address() {
            Some(address) => format!("listening on {address}"),
            None => "without the record relay".to_owned(),
        };

        log::info(format_args!(
            "Version {} started {relay}, applications: {}, services: {}",
            env!("CARGO_PKG_VERSION"),
            self.config.applications.len(),
            self.config.services.len()
        ));
    }
}

pub fn connect_applications(
    config: &Config,
    client: &Arc<Client>,
) -> Result<Vec<Arc<Api>>, String> {
    config
        .applications
        .iter()
        .map(|application| {
            Api::new(
                client.clone(),
                config.server.clone(),
                &application.token,
                &config.host,
            )
            .map(Arc::new)
        })
        .collect()
}

fn open_relay(
    relay: &config::Relay,
    config: &Config,
    buffers: Arc<Buffers>,
) -> Result<LocalRelay, String> {
    let listener = listen(relay.listen).map_err(|error| {
        format!(
            "The address {} cannot be used, {}",
            relay.listen,
            error.kind()
        )
    })?;
    let token_hashes = config
        .applications
        .iter()
        .map(|application| application.token.hash())
        .collect();

    Ok(LocalRelay {
        listener,
        relay: Arc::new(Relay::new(
            token_hashes,
            buffers,
            relay.message_bytes,
            relay.connections,
        )),
    })
}

fn listen(address: SocketAddr) -> std::io::Result<TcpListener> {
    let socket = if address.is_ipv4() {
        TcpSocket::new_v4()?
    } else {
        TcpSocket::new_v6()?
    };
    socket.set_reuseaddr(true)?;
    socket.bind(address)?;
    socket.listen(LISTEN_BACKLOG)
}

fn report_leftovers(messages: u64) {
    if messages > 0 {
        log::warning(format_args!(
            "Stopped, {messages} messages could not be sent"
        ));
    } else {
        log::info("Stopped, everything was sent");
    }
}
