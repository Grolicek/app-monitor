const LEAST_BUSY_MS = import.meta.env.MODE === 'test' ? 0 : 450;

/** A quick answer still looks like work, so nobody wonders whether the press counted. */
export async function atVisiblePace<T>(work: Promise<T>): Promise<T> {
    if (LEAST_BUSY_MS === 0) {
        return work;
    }

    const pause = new Promise((resolve) => setTimeout(resolve, LEAST_BUSY_MS));
    const [answer] = await Promise.allSettled([work, pause]);

    if (answer.status === 'rejected') {
        throw answer.reason;
    }

    return answer.value;
}
