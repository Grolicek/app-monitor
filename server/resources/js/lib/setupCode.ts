/**
 * The link from the terminal carries the code after the sign that no server and no log ever sees. It leaves the address
 * bar and the history at once.
 */
export function takeCodeFromAddress(): string | null {
    const code = new URLSearchParams(window.location.hash.slice(1)).get('code');

    if (code === null) {
        return null;
    }

    window.history.replaceState(window.history.state, '', window.location.pathname + window.location.search);

    return code === '' ? null : code;
}
