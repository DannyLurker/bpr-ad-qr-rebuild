import { onBeforeUnmount } from 'vue';

export function useKioskExitHotspot(
    clicks: number,
    windowMs: number,
    onOpen: () => void,
): () => void {
    let clickCount = 0;
    let resetTimer: ReturnType<typeof setTimeout> | undefined;

    const reset = (): void => {
        clickCount = 0;
        resetTimer = undefined;
    };

    const registerClick = (): void => {
        clickCount += 1;

        if (clickCount === 1) {
            resetTimer = setTimeout(reset, windowMs);
        }

        if (clickCount >= clicks) {
            if (resetTimer !== undefined) {
                clearTimeout(resetTimer);
            }

            reset();
            onOpen();
        }
    };

    onBeforeUnmount(() => {
        if (resetTimer !== undefined) {
            clearTimeout(resetTimer);
        }
    });

    return registerClick;
}
