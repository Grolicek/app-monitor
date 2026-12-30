use std::fmt;

use twox_hash::XxHash3_128;

pub const TOKEN_HASH_LENGTH: usize = 7;

pub type TokenHash = [u8; TOKEN_HASH_LENGTH];

/// A token that never shows itself in logs or debug output.
#[derive(Clone, PartialEq, Eq)]
pub struct Secret(String);

impl Secret {
    pub fn new(value: String) -> Self {
        Self(value)
    }

    pub fn reveal(&self) -> &str {
        &self.0
    }

    pub fn hash(&self) -> TokenHash {
        let digest = format!("{:032x}", XxHash3_128::oneshot(self.0.as_bytes()));
        let mut hash = [0; TOKEN_HASH_LENGTH];

        for (target, source) in hash.iter_mut().zip(digest.bytes()) {
            *target = source;
        }

        hash
    }
}

impl fmt::Debug for Secret {
    fn fmt(&self, formatter: &mut fmt::Formatter<'_>) -> fmt::Result {
        formatter.write_str("Secret")
    }
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn debug_output_hides_the_token() {
        assert_eq!(format!("{:?}", Secret::new("abc".into())), "Secret");
    }
}
