pub mod agent;
pub mod api;
pub mod buffers;
pub mod check;
pub mod config;
pub mod frame;
pub mod http;
pub mod log;
pub mod probe;
pub mod relay;
pub mod retry;
pub mod secret;
pub mod sender;
pub mod state;
pub mod status;

/// The release this program was built for, or the version of the package in a local build.
pub const VERSION: &str = match option_env!("MONITOR_VERSION") {
    Some(version) => version,
    None => env!("CARGO_PKG_VERSION"),
};
