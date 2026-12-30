const startedAt = Date.now();
const results = [];

function elapsed() {
    return `${String(Math.round((Date.now() - startedAt) / 1000)).padStart(4)} s`;
}

export function say(text) {
    console.log(`${elapsed()}         ${text}`);
}

export async function step(name, proof) {
    try {
        const seen = await proof();
        results.push({ name, isPassed: true });
        console.log(`${elapsed()} passed  ${name}. ${seen}`);
    } catch (error) {
        results.push({ name, isPassed: false });
        console.log(`${elapsed()} FAILED  ${name}. ${error.message}`);

        return false;
    }

    return true;
}

export async function requiredStep(name, proof) {
    if (!(await step(name, proof))) {
        throw new Error('The remaining steps need this one');
    }
}

export function assert(condition, message) {
    if (!condition) {
        throw new Error(message);
    }
}

export function pause(milliseconds) {
    return new Promise((resolve) => setTimeout(resolve, milliseconds));
}

export async function waitFor(description, seconds, probe) {
    const endsAt = Date.now() + seconds * 1000;
    let lastError = null;

    while (Date.now() < endsAt) {
        try {
            const found = await probe();

            if (found) {
                return found;
            }
        } catch (error) {
            lastError = error;
        }

        await pause(2000);
    }

    throw new Error(`${description} did not happen within ${seconds} s${lastError === null ? '' : `: ${lastError.message}`}`);
}

export function finish() {
    const failed = results.filter((result) => !result.isPassed);
    console.log(`\n${results.length - failed.length} of ${results.length} steps passed`);

    return failed.length === 0;
}
