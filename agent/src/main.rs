use std::path::PathBuf;
use std::process::ExitCode;
use std::time::Duration;

use tokio::runtime::{Builder, Runtime};
use tokio::signal::unix::{SignalKind, signal};

use monitor_agent::agent::Agent;
use monitor_agent::check::check;
use monitor_agent::config::Config;
use monitor_agent::log;
use monitor_agent::status::status;

const HELP: &str = "\
Usage: monitor-agent [--config FILE] <command>

Commands:
  run      Forward records and health reports until stopped
  check    Validate the configuration and try every connection
  status   Ask the running agent whether it answers
  version  Print the version
  help     Print this text

Without --config the agent reads /etc/monitor-agent/config.toml when it exists.
Values of the environment win over the file.
";
const BLOCKING_THREADS: usize = 4;
const BLOCKING_THREAD_LIFETIME: Duration = Duration::from_secs(1);

#[derive(Clone, Copy)]
enum Command {
    Run,
    Check,
    Status,
    Version,
    Help,
}

struct Arguments {
    command: Command,
    config: Option<PathBuf>,
}

fn main() -> ExitCode {
    let result = parse_arguments(std::env::args_os().skip(1)).and_then(execute);

    match result {
        Ok(code) => code,
        Err(reason) => {
            log::error(reason);
            ExitCode::FAILURE
        }
    }
}

fn parse_arguments(
    mut arguments: impl Iterator<Item = std::ffi::OsString>,
) -> Result<Arguments, String> {
    let mut command = None;
    let mut config = std::env::var_os("MONITOR_CONFIG").map(PathBuf::from);

    while let Some(argument) = arguments.next() {
        let parsed = match argument.to_str() {
            Some("--config" | "-c") => {
                let path = arguments.next().ok_or("--config needs a file")?;
                config = Some(PathBuf::from(path));
                continue;
            }
            Some("run") => Command::Run,
            Some("check") => Command::Check,
            Some("status") => Command::Status,
            Some("version" | "--version" | "-V") => Command::Version,
            Some("help" | "--help" | "-h") => Command::Help,
            _ => return Err("Unknown argument, try `monitor-agent help`".into()),
        };

        if command.replace(parsed).is_some() {
            return Err("Only one command is allowed, try `monitor-agent help`".into());
        }
    }

    Ok(Arguments {
        command: command.unwrap_or(Command::Help),
        config,
    })
}

fn execute(arguments: Arguments) -> Result<ExitCode, String> {
    match arguments.command {
        Command::Version => {
            print(concat!("monitor-agent ", env!("CARGO_PKG_VERSION"), "\n"));
            return Ok(ExitCode::SUCCESS);
        }
        Command::Help => {
            print(HELP);
            return Ok(ExitCode::SUCCESS);
        }
        Command::Run | Command::Check | Command::Status => {}
    }

    let environment = |key: &str| std::env::var(key).ok().filter(|value| !value.is_empty());
    let config = Config::load(arguments.config.as_deref(), &environment)?;
    log::set_level(config.log);
    let runtime = build_runtime()?;

    match arguments.command {
        Command::Run => {
            runtime.block_on(run(config))?;
            Ok(ExitCode::SUCCESS)
        }
        Command::Check => {
            let all_work = runtime
                .block_on(check(&config, &mut std::io::stdout()))
                .map_err(|_| "The result cannot be written".to_owned())?;

            Ok(if all_work {
                ExitCode::SUCCESS
            } else {
                ExitCode::FAILURE
            })
        }
        _ => {
            let message = runtime.block_on(status(&config))?;
            print(&format!("{message}\n"));
            Ok(ExitCode::SUCCESS)
        }
    }
}

fn build_runtime() -> Result<Runtime, String> {
    Builder::new_current_thread()
        .enable_all()
        .max_blocking_threads(BLOCKING_THREADS)
        .thread_keep_alive(BLOCKING_THREAD_LIFETIME)
        .build()
        .map_err(|error| format!("The program cannot start, {}", error.kind()))
}

async fn run(config: Config) -> Result<(), String> {
    let listen_for = |kind| signal(kind).map_err(|_| "Signals cannot be handled".to_owned());
    let mut terminate = listen_for(SignalKind::terminate())?;
    let mut interrupt = listen_for(SignalKind::interrupt())?;
    let shutdown = async move {
        tokio::select! {
            _ = terminate.recv() => {}
            _ = interrupt.recv() => {}
        }
    };

    Agent::prepare(config)?.run(shutdown).await;

    Ok(())
}

fn print(text: &str) {
    use std::io::Write;

    let _ = std::io::stdout().write_all(text.as_bytes());
}
