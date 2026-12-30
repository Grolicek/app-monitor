use std::hash::{BuildHasher, Hasher, RandomState};
use std::time::{Duration, SystemTime};

const DELAYS: [Duration; 6] = [
    Duration::from_millis(2_500),
    Duration::from_secs(5),
    Duration::from_secs(10),
    Duration::from_secs(15),
    Duration::from_secs(30),
    Duration::from_secs(60),
];
const LONGEST_ORDERED_DELAY: Duration = Duration::from_secs(24 * 3600);
const SHORTEST_ORDERED_DELAY: Duration = Duration::from_secs(1);

/// The wait after a number of failures in a row, spread by up to a fifth.
pub fn delay_after(failures: u32) -> Duration {
    let step = usize::try_from(failures.saturating_sub(1)).unwrap_or(usize::MAX);
    let delay = DELAYS.get(step).copied().unwrap_or(Duration::from_secs(60));

    delay + delay.mul_f64(random_fraction() / 5.0)
}

pub fn random_fraction() -> f64 {
    let random = RandomState::new().build_hasher().finish();

    f64::from(u16::try_from(random % 1_000).unwrap_or(0)) / 1_000.0
}

/// Turns seconds chosen by the server into a wait within sane limits.
pub fn ordered_delay(seconds: f64) -> Duration {
    Duration::try_from_secs_f64(seconds)
        .unwrap_or(SHORTEST_ORDERED_DELAY)
        .clamp(SHORTEST_ORDERED_DELAY, LONGEST_ORDERED_DELAY)
}

/// Reads a `Retry-After` header with seconds or a date.
pub fn parse_retry_after(value: &str, now: SystemTime) -> Option<Duration> {
    let value = value.trim();

    if let Ok(seconds) = value.parse::<u32>() {
        return Some(ordered_delay(f64::from(seconds)));
    }

    let until = httpdate::parse_http_date(value).ok()?;
    let seconds = until.duration_since(now).unwrap_or_default().as_secs_f64();

    Some(ordered_delay(seconds))
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn delays_grow_and_stay_bounded() {
        assert!(delay_after(1) >= Duration::from_millis(2_500));
        assert!(delay_after(1) <= Duration::from_secs(3));
        assert!(delay_after(u32::MAX) <= Duration::from_secs(72));
    }

    #[test]
    fn retry_after_accepts_seconds_and_dates() {
        let now = httpdate::parse_http_date("Sun, 06 Nov 1994 08:49:07 GMT").unwrap();

        assert_eq!(
            parse_retry_after("120", now),
            Some(Duration::from_secs(120))
        );
        assert_eq!(
            parse_retry_after("Sun, 06 Nov 1994 08:49:37 GMT", now),
            Some(Duration::from_secs(30))
        );
        assert_eq!(parse_retry_after("soon", now), None);
        assert_eq!(
            parse_retry_after("4294967295", now),
            Some(LONGEST_ORDERED_DELAY)
        );
    }

    #[test]
    fn ordered_delays_survive_strange_numbers() {
        assert_eq!(ordered_delay(-5.0), SHORTEST_ORDERED_DELAY);
        assert_eq!(ordered_delay(f64::NAN), SHORTEST_ORDERED_DELAY);
        assert_eq!(ordered_delay(1e12), LONGEST_ORDERED_DELAY);
    }
}
