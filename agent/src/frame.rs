use crate::secret::{TOKEN_HASH_LENGTH, TokenHash};

pub const ACKNOWLEDGEMENT: &[u8] = b"2:OK";
pub const PING: &[u8] = b"PING";

const VERSION: &[u8] = b"v1";
const MAXIMUM_LENGTH_DIGITS: usize = 10;
const MAXIMUM_HEADER_BYTES: usize = 64;

#[derive(Debug, PartialEq, Eq)]
pub struct Header {
    pub payload_start: usize,
    pub payload_length: usize,
    pub version_is_known: bool,
    pub token_hash: Option<TokenHash>,
}

#[derive(Debug, PartialEq, Eq)]
pub struct BrokenFrame;

/// Reads `<length>:<version>:<token hash>:`, or `None` until all of it is there.
pub fn parse_header(bytes: &[u8]) -> Result<Option<Header>, BrokenFrame> {
    let window = bytes.get(..MAXIMUM_HEADER_BYTES).unwrap_or(bytes);
    let mut parts = window.splitn(4, |byte| *byte == b':');
    let digits = parts.next().unwrap_or_default();
    let length = parse_length(digits)?;

    let (Some(version), Some(token_hash), Some(_)) = (parts.next(), parts.next(), parts.next())
    else {
        if window.len() == MAXIMUM_HEADER_BYTES {
            return Err(BrokenFrame);
        }

        return Ok(None);
    };

    let counted_header = version.len() + 1 + token_hash.len() + 1;
    let payload_length = length.checked_sub(counted_header).ok_or(BrokenFrame)?;

    Ok(Some(Header {
        payload_start: digits.len() + 1 + counted_header,
        payload_length,
        version_is_known: version == VERSION,
        token_hash: <[u8; TOKEN_HASH_LENGTH]>::try_from(token_hash).ok(),
    }))
}

fn parse_length(digits: &[u8]) -> Result<usize, BrokenFrame> {
    if digits.len() > MAXIMUM_LENGTH_DIGITS || !digits.iter().all(u8::is_ascii_digit) {
        return Err(BrokenFrame);
    }

    digits.iter().try_fold(0_usize, |total, digit| {
        total
            .checked_mul(10)
            .and_then(|total| total.checked_add(usize::from(digit - b'0')))
            .ok_or(BrokenFrame)
    })
}

/// Returns the content of a JSON array without its brackets.
pub fn array_content(payload: &[u8]) -> Option<&[u8]> {
    let content = payload
        .trim_ascii()
        .strip_prefix(b"[")?
        .strip_suffix(b"]")?;

    Some(content.trim_ascii())
}

pub fn ping(token_hash: TokenHash) -> Vec<u8> {
    let length = VERSION.len() + 1 + token_hash.len() + 1 + PING.len();
    let mut message = format!("{length}:").into_bytes();
    message.extend_from_slice(VERSION);
    message.push(b':');
    message.extend_from_slice(&token_hash);
    message.push(b':');
    message.extend_from_slice(PING);

    message
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn a_complete_header_is_read() {
        let header = parse_header(b"14:v1:abcdefg:[1]").unwrap().unwrap();

        assert_eq!(header.payload_start, 14);
        assert_eq!(header.payload_length, 3);
        assert!(header.version_is_known);
        assert_eq!(header.token_hash, Some(*b"abcdefg"));
    }

    #[test]
    fn every_unfinished_header_asks_for_more() {
        let message = b"14:v1:abcdefg:";

        for end in 0..message.len() {
            assert_eq!(parse_header(&message[..end]), Ok(None), "{end}");
        }
    }

    #[test]
    fn broken_headers_are_refused() {
        let endless = [b'1'; 64];
        let no_separator = [b"9:".as_slice(), &[b'x'; 64]].concat();
        let broken: [&[u8]; 7] = [
            b"GET / HTTP/1.1",
            b"-5:v1:abcdefg:",
            b"+14:v1:abcdefg:",
            b"99999999999:v1:abcdefg:",
            b"3:v1:abcdefg:[1]",
            &endless,
            &no_separator,
        ];

        for bytes in broken {
            assert_eq!(parse_header(bytes), Err(BrokenFrame));
        }
    }

    #[test]
    fn another_version_and_hash_length_are_noticed() {
        let header = parse_header(b"9:v2:abc:[]").unwrap().unwrap();

        assert!(!header.version_is_known);
        assert_eq!(header.token_hash, None);
    }

    #[test]
    fn brackets_are_cut_and_other_payloads_refused() {
        assert_eq!(
            array_content(b" [ {\"a\":[1]} ] "),
            Some(&b"{\"a\":[1]}"[..])
        );
        assert_eq!(array_content(b"[]"), Some(&b""[..]));
        assert_eq!(array_content(b"["), None);
        assert_eq!(array_content(b"{}"), None);
        assert_eq!(array_content(b""), None);
    }

    #[test]
    fn a_ping_is_a_valid_frame() {
        let message = ping(*b"abcdefg");
        let header = parse_header(&message).unwrap().unwrap();

        assert_eq!(&message[header.payload_start..], PING);
        assert_eq!(header.payload_length, PING.len());
    }
}
