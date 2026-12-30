use std::io::{self, Write};
use std::sync::Arc;

use crate::agent::connect_applications;
use crate::config::Config;
use crate::http::Client;
use crate::probe::read_service;

/// Tries every connection once and returns whether all of them work.
pub async fn check(config: &Config, output: &mut impl Write) -> io::Result<bool> {
    writeln!(output, "The configuration is valid.")?;
    write_advice(config, output)?;

    let prepared = Client::new(config.ca_file.as_deref()).and_then(|client| {
        let client = Arc::new(client);
        connect_applications(config, &client).map(|apis| (client, apis))
    });
    let (client, apis) = match prepared {
        Ok(prepared) => prepared,
        Err(reason) => {
            writeln!(output, "{reason}.")?;
            return Ok(false);
        }
    };
    let mut all_work = true;

    for (application, api) in config.applications.iter().zip(&apis) {
        let name = &application.name;

        match api.authenticate().await {
            Ok(_) => writeln!(output, "{name}: the monitor accepts the token.")?,
            Err(outcome) => {
                all_work = false;
                writeln!(output, "{name}: signing in failed, {}.", outcome.reason)?;
            }
        }
    }

    for service in &config.services {
        let name = &service.name;
        let reading = read_service(&client, service).await;

        match (reading.status, reading.error) {
            (Some(status), None) => {
                writeln!(output, "{name}: sent a health report with status {status}.")?;
            }
            (_, error) => {
                all_work = false;
                writeln!(output, "{name}: {}.", error.unwrap_or_default())?;
            }
        }
    }

    Ok(all_work)
}

fn write_advice(config: &Config, output: &mut impl Write) -> io::Result<()> {
    let is_local_server = matches!(config.server.host(), "localhost" | "127.0.0.1" | "::1");

    if !config.server.is_secure() && !is_local_server {
        writeln!(
            output,
            "Warning: the monitor is reached without https, so tokens and records are readable on the way."
        )?;
    }

    match &config.relay {
        Some(relay) if !relay.listen.ip().is_loopback() => writeln!(
            output,
            "Warning: the record relay listens on {}, so other machines may reach it.",
            relay.listen
        ),
        Some(relay) => writeln!(output, "The record relay uses {}.", relay.listen),
        None => writeln!(output, "The record relay is turned off."),
    }
}
