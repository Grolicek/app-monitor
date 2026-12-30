use std::io::Read;
use std::net::SocketAddr;
use std::path::{Path, PathBuf};
use std::time::Duration;

use serde::Deserialize;

use crate::http::Address;
use crate::log::Level;
use crate::secret::Secret;

pub const DEFAULT_PATH: &str = "/etc/monitor-agent/config.toml";

const DEFAULT_LISTEN: &str = "127.0.0.1:2407";
const MEGABYTE: usize = 1_000_000;
const CONFIGURATION_LIMIT: u64 = 1_000_000;
const TOKEN_LIMIT: u64 = 4_096;
const APPLICATION_LIMIT: usize = 100;
const SERVICE_LIMIT: usize = 200;
const LONGEST_NAME: usize = 120;

#[derive(Deserialize, Default)]
#[serde(deny_unknown_fields, default)]
struct FileContent {
    server: Option<String>,
    ca_file: Option<PathBuf>,
    host: Option<String>,
    log: Option<String>,
    state_folder: Option<PathBuf>,
    relay: RelayContent,
    heartbeat: HeartbeatContent,
    applications: Vec<ApplicationContent>,
    services: Vec<ServiceContent>,
}

#[derive(Deserialize)]
#[serde(deny_unknown_fields, default)]
struct RelayContent {
    enabled: bool,
    listen: Option<String>,
    connections: usize,
    message_megabytes: usize,
    buffer_megabytes: usize,
    batch_seconds: u64,
}

impl Default for RelayContent {
    fn default() -> Self {
        Self {
            enabled: true,
            listen: None,
            connections: 128,
            message_megabytes: 8,
            buffer_megabytes: 8,
            batch_seconds: 10,
        }
    }
}

#[derive(Deserialize)]
#[serde(deny_unknown_fields, default)]
struct HeartbeatContent {
    name: Option<String>,
    every_seconds: u64,
}

impl Default for HeartbeatContent {
    fn default() -> Self {
        Self {
            name: None,
            every_seconds: 60,
        }
    }
}

#[derive(Deserialize, Default)]
#[serde(deny_unknown_fields)]
struct ApplicationContent {
    name: String,
    token: Option<String>,
    token_file: Option<PathBuf>,
    token_env: Option<String>,
}

#[derive(Deserialize)]
#[serde(deny_unknown_fields)]
struct ServiceContent {
    name: String,
    application: Option<String>,
    kind: Option<String>,
    url: String,
    socket: Option<PathBuf>,
    #[serde(default = "default_service_interval")]
    every_seconds: u64,
    #[serde(default = "default_service_timeout")]
    timeout_seconds: u64,
}

fn default_service_interval() -> u64 {
    30
}

fn default_service_timeout() -> u64 {
    5
}

#[derive(Debug)]
pub struct Config {
    pub server: Address,
    pub ca_file: Option<PathBuf>,
    pub host: String,
    pub log: Level,
    pub state_folder: Option<PathBuf>,
    pub relay: Option<Relay>,
    pub heartbeat: Heartbeat,
    pub applications: Vec<Application>,
    pub services: Vec<Service>,
}

#[derive(Debug)]
pub struct Relay {
    pub listen: SocketAddr,
    pub connections: usize,
    pub message_bytes: usize,
    pub buffer_bytes: usize,
    pub batch_age: Duration,
}

#[derive(Clone, Debug)]
pub struct Heartbeat {
    pub name: String,
    pub every: Duration,
}

#[derive(Debug)]
pub struct Application {
    pub name: String,
    pub token: Secret,
}

#[derive(Debug)]
pub struct Service {
    pub name: String,
    pub application: usize,
    pub kind: Option<String>,
    pub address: Address,
    pub socket: Option<PathBuf>,
    pub every: Duration,
    pub time_limit: Duration,
}

type Environment<'a> = &'a dyn Fn(&str) -> Option<String>;

impl Config {
    /// Reads the file, then lets values of the environment win.
    pub fn load(path: Option<&Path>, environment: Environment<'_>) -> Result<Self, String> {
        let content = match path {
            Some(path) => read_content(path)?,
            None if Path::new(DEFAULT_PATH).exists() => read_content(Path::new(DEFAULT_PATH))?,
            None => FileContent::default(),
        };

        Self::from_content(content, environment)
    }

    fn from_content(
        mut content: FileContent,
        environment: Environment<'_>,
    ) -> Result<Self, String> {
        let server_text = environment("MONITOR_SERVER")
            .or(content.server.take())
            .ok_or("The address of the monitor is missing, set `server` or MONITOR_SERVER")?;
        let server = Address::parse(server_text.trim())
            .map_err(|reason| format!("The server address cannot be used, {reason}"))?;
        let host = environment("MONITOR_HOST")
            .or(content.host.take())
            .unwrap_or_else(system_host_name);
        check_name("host", &host)?;

        let applications = read_applications(content.applications, environment)?;
        let services = content
            .services
            .into_iter()
            .map(|service| read_service(service, &applications))
            .collect::<Result<Vec<_>, _>>()?;
        check_services(&services)?;

        let level_text = environment("MONITOR_LOG")
            .or(content.log)
            .unwrap_or_else(|| "info".into());
        let log = Level::parse(&level_text)
            .ok_or("The log level must be error, warning, info or debug")?;

        Ok(Self {
            server,
            ca_file: environment("MONITOR_CA_FILE")
                .map(PathBuf::from)
                .or(content.ca_file),
            log,
            state_folder: environment("MONITOR_STATE_FOLDER")
                .map(PathBuf::from)
                .or(content.state_folder),
            relay: read_relay(content.relay, environment)?,
            heartbeat: read_heartbeat(content.heartbeat, &host)?,
            host,
            applications,
            services,
        })
    }
}

fn read_content(path: &Path) -> Result<FileContent, String> {
    let text = read_limited(path, CONFIGURATION_LIMIT)
        .map_err(|reason| format!("The configuration {} {reason}", path.display()))?;

    parse_content(&text).map_err(|reason| {
        format!(
            "The configuration {} is not valid, {reason}",
            path.display()
        )
    })
}

fn parse_content(text: &str) -> Result<FileContent, String> {
    toml::from_str(text).map_err(|error| {
        let line = error
            .span()
            .and_then(|span| text.get(..span.start))
            .map_or(1, |before| before.matches('\n').count() + 1);

        match nameable_mistake(error.message()) {
            Some(mistake) => format!("line {line}, {mistake}"),
            None => format!("line {line}"),
        }
    })
}

/// Lets only messages about keys through, others may quote a token.
fn nameable_mistake(message: &str) -> Option<&str> {
    ["unknown field", "missing field", "duplicate key"]
        .iter()
        .any(|start| message.starts_with(start))
        .then_some(message)
}

fn read_limited(path: &Path, limit: u64) -> Result<String, &'static str> {
    let file = std::fs::File::open(path).map_err(|_| "cannot be opened")?;
    let mut text = String::new();
    let length = file
        .take(limit + 1)
        .read_to_string(&mut text)
        .map_err(|_| "cannot be read as text")?;

    if u64::try_from(length).unwrap_or(u64::MAX) > limit {
        return Err("is too large");
    }

    Ok(text)
}

fn read_applications(
    contents: Vec<ApplicationContent>,
    environment: Environment<'_>,
) -> Result<Vec<Application>, String> {
    let mut contents = contents;
    let token = environment("MONITOR_TOKEN");
    let token_file = environment("MONITOR_TOKEN_FILE").map(PathBuf::from);

    if token.is_some() || token_file.is_some() {
        contents.push(ApplicationContent {
            name: environment("MONITOR_APPLICATION").unwrap_or_else(|| "application".into()),
            token,
            token_file,
            token_env: None,
        });
    }

    if contents.is_empty() {
        return Err(
            "No application is configured, add one to `applications` or set MONITOR_TOKEN".into(),
        );
    }

    if contents.len() > APPLICATION_LIMIT {
        return Err(format!(
            "At most {APPLICATION_LIMIT} applications are allowed"
        ));
    }

    let mut applications: Vec<Application> = Vec::with_capacity(contents.len());

    for content in contents {
        let application = read_application(content, environment)?;

        for other in &applications {
            if other.name == application.name {
                return Err(format!("The application {} is there twice", other.name));
            }

            if other.token.hash() == application.token.hash() {
                return Err(format!(
                    "The applications {} and {} need different tokens",
                    other.name, application.name
                ));
            }
        }

        applications.push(application);
    }

    Ok(applications)
}

fn read_application(
    content: ApplicationContent,
    environment: Environment<'_>,
) -> Result<Application, String> {
    check_name("application", &content.name)?;
    let name = content.name;
    let token = match (content.token, content.token_file, content.token_env) {
        (Some(token), None, None) => token,
        (None, Some(path), None) => read_limited(&path, TOKEN_LIMIT)
            .map_err(|reason| format!("The token file {} of {name} {reason}", path.display()))?,
        (None, None, Some(variable)) => environment(&variable).ok_or_else(|| {
            format!("The variable {variable} with the token of {name} is not set")
        })?,
        _ => {
            return Err(format!(
                "The application {name} needs exactly one of `token`, `token_file` and `token_env`"
            ));
        }
    };
    let token = token.trim();

    if token.is_empty() || !token.bytes().all(|byte| byte.is_ascii_graphic()) {
        return Err(format!(
            "The token of {name} is empty or has invalid characters"
        ));
    }

    Ok(Application {
        name,
        token: Secret::new(token.to_owned()),
    })
}

fn read_service(content: ServiceContent, applications: &[Application]) -> Result<Service, String> {
    check_name("service", &content.name)?;
    let name = content.name;
    let application = match &content.application {
        Some(wanted) => applications
            .iter()
            .position(|application| &application.name == wanted)
            .ok_or_else(|| format!("The service {name} names an unknown application"))?,
        None if applications.len() == 1 => 0,
        None => return Err(format!("The service {name} needs an `application`")),
    };
    let address = Address::parse(&content.url)
        .map_err(|reason| format!("The url of the service {name} cannot be used, {reason}"))?;

    if content.socket.is_some() && address.is_secure() {
        return Err(format!(
            "The service {name} uses a socket, so its url must start with http://"
        ));
    }

    check_range("every_seconds", content.every_seconds, 5, 86_400)?;
    check_range("timeout_seconds", content.timeout_seconds, 1, 30)?;

    Ok(Service {
        name,
        application,
        kind: content.kind,
        address,
        socket: content.socket,
        every: Duration::from_secs(content.every_seconds),
        time_limit: Duration::from_secs(content.timeout_seconds),
    })
}

fn check_services(services: &[Service]) -> Result<(), String> {
    if services.len() > SERVICE_LIMIT {
        return Err(format!("At most {SERVICE_LIMIT} services are allowed"));
    }

    for (index, service) in services.iter().enumerate() {
        let is_repeated = services
            .iter()
            .take(index)
            .any(|other| other.name == service.name && other.application == service.application);

        if is_repeated {
            return Err(format!("The service {} is there twice", service.name));
        }
    }

    Ok(())
}

fn read_relay(
    content: RelayContent,
    environment: Environment<'_>,
) -> Result<Option<Relay>, String> {
    if !content.enabled {
        return Ok(None);
    }

    let listen = environment("MONITOR_LISTEN")
        .or(content.listen)
        .unwrap_or_else(|| DEFAULT_LISTEN.into())
        .parse()
        .map_err(|_| "The listen address must be an IP address with a port")?;
    check_range("connections", content.connections as u64, 1, 10_000)?;
    check_range(
        "message_megabytes",
        content.message_megabytes as u64,
        1,
        100,
    )?;
    check_range(
        "buffer_megabytes",
        content.buffer_megabytes as u64,
        1,
        1_000,
    )?;
    check_range("batch_seconds", content.batch_seconds, 1, 300)?;

    Ok(Some(Relay {
        listen,
        connections: content.connections,
        message_bytes: content.message_megabytes * MEGABYTE,
        buffer_bytes: content.buffer_megabytes * MEGABYTE,
        batch_age: Duration::from_secs(content.batch_seconds),
    }))
}

fn read_heartbeat(content: HeartbeatContent, host: &str) -> Result<Heartbeat, String> {
    let name = content.name.unwrap_or_else(|| format!("Agent {host}"));
    check_name("heartbeat", &name)?;
    check_range("every_seconds", content.every_seconds, 10, 3_600)?;

    Ok(Heartbeat {
        name,
        every: Duration::from_secs(content.every_seconds),
    })
}

fn check_name(kind: &str, name: &str) -> Result<(), String> {
    let is_valid = !name.trim().is_empty()
        && name.chars().count() <= LONGEST_NAME
        && !name.chars().any(char::is_control);

    if is_valid {
        Ok(())
    } else {
        Err(format!(
            "The {kind} name must have 1 to {LONGEST_NAME} printable characters"
        ))
    }
}

fn check_range(key: &str, value: u64, minimum: u64, maximum: u64) -> Result<(), String> {
    if (minimum..=maximum).contains(&value) {
        Ok(())
    } else {
        Err(format!("`{key}` must be between {minimum} and {maximum}"))
    }
}

fn system_host_name() -> String {
    std::fs::read_to_string("/proc/sys/kernel/hostname")
        .ok()
        .map(|name| name.trim().to_owned())
        .filter(|name| !name.is_empty())
        .unwrap_or_else(|| "unknown".into())
}

#[cfg(test)]
mod tests {
    use super::*;

    fn none(_: &str) -> Option<String> {
        None
    }

    fn load(text: &str) -> Result<Config, String> {
        Config::from_content(parse_content(text)?, &none)
    }

    #[test]
    fn the_shipped_example_is_valid() {
        let content = parse_content(include_str!("../packaging/config.example.toml")).unwrap();
        let tokens = |key: &str| (key == "SHOP_TOKEN").then(|| "secret".to_owned());
        let config = Config::from_content(content, &tokens).unwrap();

        assert_eq!(config.services.len(), 2);
    }

    #[test]
    fn the_environment_alone_is_enough() {
        let environment = |key: &str| match key {
            "MONITOR_SERVER" => Some("https://monitor.example.com".to_owned()),
            "MONITOR_TOKEN" => Some(" secret\n".to_owned()),
            _ => None,
        };
        let config = Config::from_content(FileContent::default(), &environment).unwrap();

        assert_eq!(config.applications[0].token.reveal(), "secret");
        assert_eq!(config.relay.unwrap().listen.port(), 2407);
    }

    #[test]
    fn mistakes_are_named_without_the_token() {
        let start = "server = \"https://a.example\"\n";
        let mistakes = [
            ("", "address of the monitor"),
            ("server = \"nonsense\"", "must start with"),
            (start, "No application"),
            (
                &format!("{start}[[applications]]\nname = \"a\"\ntoken = \"hush\nx"),
                "line ",
            ),
            (
                &format!("{start}[[applications]]\nname = \"a\"\ntoken = [\"hush\"]"),
                "line 4",
            ),
            (
                &format!("{start}\nservr = \"hush\""),
                "unknown field `servr`",
            ),
            (
                &format!("{start}[[applications]]\nname = \"a\"\ntoken = \"hush hush\""),
                "invalid characters",
            ),
            (
                &format!("{start}[[applications]]\nname = \"a\""),
                "exactly one",
            ),
            (
                &format!(
                    "{start}[[applications]]\nname = \"a\"\ntoken = \"hush\"\n\
                     [[applications]]\nname = \"b\"\ntoken = \"hush\""
                ),
                "different tokens",
            ),
            (
                &format!(
                    "{start}[[applications]]\nname = \"a\"\ntoken = \"hush\"\n\
                     [[services]]\nname = \"s\"\nurl = \"http://a\"\nevery_seconds = 1"
                ),
                "between 5 and",
            ),
        ];

        for (text, expected) in mistakes {
            let reason = load(text).unwrap_err();

            assert!(reason.contains(expected), "{reason}");
            assert!(!reason.contains("hush"), "{reason}");
        }
    }

    #[test]
    fn debug_output_of_the_configuration_hides_tokens() {
        let config = load(
            "server = \"https://a.example\"\n[[applications]]\nname = \"a\"\ntoken = \"hush\"",
        )
        .unwrap();

        assert!(!format!("{config:?}").contains("hush"));
    }
}
