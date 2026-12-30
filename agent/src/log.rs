use std::fmt::Display;
use std::io::Write;
use std::sync::atomic::{AtomicU8, Ordering};
use std::sync::{Mutex, PoisonError};
use std::time::Duration;

use tokio::time::Instant;

#[derive(Clone, Copy, Debug, PartialEq, Eq, PartialOrd, Ord)]
#[repr(u8)]
pub enum Level {
    Error = 0,
    Warning = 1,
    Info = 2,
    Debug = 3,
}

impl Level {
    pub fn parse(text: &str) -> Option<Self> {
        match text {
            "error" => Some(Self::Error),
            "warning" => Some(Self::Warning),
            "info" => Some(Self::Info),
            "debug" => Some(Self::Debug),
            _ => None,
        }
    }

    fn label(self) -> &'static str {
        match self {
            Self::Error => "error",
            Self::Warning => "warning",
            Self::Info => "info",
            Self::Debug => "debug",
        }
    }
}

static MAXIMUM_LEVEL: AtomicU8 = AtomicU8::new(Level::Info as u8);

pub fn set_level(level: Level) {
    MAXIMUM_LEVEL.store(level as u8, Ordering::Relaxed);
}

fn write(level: Level, message: impl Display) {
    if level as u8 > MAXIMUM_LEVEL.load(Ordering::Relaxed) {
        return;
    }

    let _ = writeln!(std::io::stderr().lock(), "[{}] {message}", level.label());
}

pub fn error(message: impl Display) {
    write(Level::Error, message);
}

pub fn warning(message: impl Display) {
    write(Level::Warning, message);
}

pub fn info(message: impl Display) {
    write(Level::Info, message);
}

pub fn debug(message: impl Display) {
    write(Level::Debug, message);
}

/// Makes text from outside safe for one short log line.
pub fn printable(text: &str, maximum_characters: usize) -> String {
    text.chars()
        .take(maximum_characters)
        .map(|character| {
            if character.is_control() {
                ' '
            } else {
                character
            }
        })
        .collect()
}

const QUIET_PERIOD: Duration = Duration::from_secs(60);

/// Lets one message a minute through and counts the rest.
#[derive(Default)]
pub struct Throttle {
    state: Mutex<ThrottleState>,
}

#[derive(Default)]
struct ThrottleState {
    last_written: Option<Instant>,
    suppressed: u64,
}

impl Throttle {
    pub fn warning(&self, message: impl Display) {
        let Some(suppressed) = self.pass(Instant::now()) else {
            return;
        };

        if suppressed == 0 {
            warning(message);
        } else {
            warning(format_args!("{message}, {suppressed} similar before"));
        }
    }

    fn pass(&self, now: Instant) -> Option<u64> {
        let mut state = self.state.lock().unwrap_or_else(PoisonError::into_inner);
        let is_quiet = state
            .last_written
            .is_some_and(|written| now.duration_since(written) < QUIET_PERIOD);

        if is_quiet {
            state.suppressed += 1;
            return None;
        }

        state.last_written = Some(now);

        Some(std::mem::take(&mut state.suppressed))
    }
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn a_throttle_counts_what_it_holds_back() {
        let throttle = Throttle::default();
        let start = Instant::now();

        assert_eq!(throttle.pass(start), Some(0));
        assert_eq!(throttle.pass(start), None);
        assert_eq!(throttle.pass(start + Duration::from_secs(59)), None);
        assert_eq!(throttle.pass(start + Duration::from_secs(60)), Some(2));
    }

    #[test]
    fn printable_text_has_no_line_breaks_and_a_limit() {
        assert_eq!(printable("a\nb\u{1b}[31mc", 6), "a b [3");
    }
}
