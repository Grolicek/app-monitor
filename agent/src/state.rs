use std::fs::{self, DirBuilder, File, OpenOptions};
use std::io::{self, Read, Write};
use std::os::unix::fs::{DirBuilderExt, OpenOptionsExt};
use std::path::{Path, PathBuf};
use std::time::{SystemTime, UNIX_EPOCH};

use crate::log;
use crate::secret::TokenHash;

const ENDING: &str = "batch";
const UNFINISHED: &str = "unfinished";
const PRIVATE_FILE: u32 = 0o600;
const PRIVATE_FOLDER: u32 = 0o700;
const GZIP_START: [u8; 2] = [0x1f, 0x8b];

/// A batch of an earlier run. Its file stays until the batch is delivered or dropped.
pub struct Stored {
    pub file: PathBuf,
    pub body: Vec<u8>,
    pub messages: u64,
}

/// Keeps batches that could not be sent while the agent is replaced.
pub struct State {
    folder: PathBuf,
}

impl State {
    pub fn open(folder: &Path) -> io::Result<Self> {
        DirBuilder::new()
            .recursive(true)
            .mode(PRIVATE_FOLDER)
            .create(folder)?;
        let state = Self {
            folder: folder.to_owned(),
        };
        state.write_file(&state.unfinished(), b"")?;
        fs::remove_file(state.unfinished())?;

        Ok(state)
    }

    /// Returns the batches of one application, oldest first. Files that are too large or broken are left alone.
    pub fn load(&self, application: &TokenHash, largest_bytes: usize) -> io::Result<Vec<Stored>> {
        let start = format!("{}-", String::from_utf8_lossy(application));
        let mut names: Vec<String> = fs::read_dir(&self.folder)?
            .filter_map(|entry| entry.ok()?.file_name().into_string().ok())
            .filter(|name| name.starts_with(&start))
            .collect();
        names.sort_unstable();

        Ok(names
            .iter()
            .filter_map(|name| {
                let messages = messages_in(name)?;
                let file = self.folder.join(name);

                match read_batch(&file, largest_bytes) {
                    Ok(body) => Some(Stored {
                        file,
                        body,
                        messages,
                    }),
                    Err(error) => {
                        log::warning(format_args!(
                            "The kept batch {name} cannot be used, {}",
                            error.kind()
                        ));
                        None
                    }
                }
            })
            .collect())
    }

    pub fn save(
        &self,
        application: &TokenHash,
        position: usize,
        body: &[u8],
        messages: u64,
    ) -> io::Result<()> {
        let now = SystemTime::now()
            .duration_since(UNIX_EPOCH)
            .unwrap_or_default()
            .as_millis();
        let name = format!(
            "{}-{now:015}-{position:06}-{messages}.{ENDING}",
            String::from_utf8_lossy(application)
        );
        let written = self
            .write_file(&self.unfinished(), body)
            .and_then(|()| fs::rename(self.unfinished(), self.folder.join(name)));

        if written.is_err() {
            let _ = fs::remove_file(self.unfinished());
        }

        written
    }

    /// Makes the names of the saved files survive a power cut.
    pub fn settle(&self) {
        let _ = File::open(&self.folder).and_then(|folder| folder.sync_all());
    }

    fn unfinished(&self) -> PathBuf {
        self.folder.join(UNFINISHED)
    }

    fn write_file(&self, path: &Path, body: &[u8]) -> io::Result<()> {
        let _ = fs::remove_file(path);
        let mut file = OpenOptions::new()
            .write(true)
            .create_new(true)
            .mode(PRIVATE_FILE)
            .open(path)?;
        file.write_all(body)?;
        file.sync_all()
    }
}

fn messages_in(name: &str) -> Option<u64> {
    let (start, ending) = name.rsplit_once('.')?;

    if ending != ENDING {
        return None;
    }

    start.rsplit_once('-')?.1.parse().ok()
}

fn read_batch(path: &Path, largest_bytes: usize) -> io::Result<Vec<u8>> {
    let limit = u64::try_from(largest_bytes).unwrap_or(u64::MAX);
    let mut body = Vec::new();
    File::open(path)?
        .take(limit.saturating_add(1))
        .read_to_end(&mut body)?;

    if body.len() > largest_bytes || !body.starts_with(&GZIP_START) {
        return Err(io::ErrorKind::InvalidData.into());
    }

    Ok(body)
}
