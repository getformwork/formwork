/**
 * Whether the system is a Mac, where `Mod` in the shortcuts is Cmd instead of Ctrl
 */
export const isMac = typeof navigator !== "undefined" ? /Mac|iP(hone|[oa]d)/.test(navigator.platform) : false;

/**
 * Modifiers of the shortcuts in the order of the systems, with their symbols on Mac and their names
 * in `aria-keyshortcuts`
 */
const modifiers = [
    ["Ctrl", "⌃", "Control"],
    ["Alt", "⌥", "Alt"],
    ["Shift", "⇧", "Shift"],
    ["Meta", "⌘", "Meta"],
] as const;

/**
 * Format a shortcut written as in the keymaps of the editors, like `Mod-b` or `Shift-Ctrl-8`, as
 * shown to the user (`⌘B` on Mac, `Ctrl+B` elsewhere) and as the value of `aria-keyshortcuts`
 *
 * @param mac Whether to format the shortcut for Mac
 */
export function formatShortcut(shortcut: string, mac = isMac) {
    const parts = shortcut.split(/-(?!$)/);
    const key = parts.pop() ?? "";
    const names = new Set(parts.map((part) => (part === "Mod" ? (mac ? "Meta" : "Ctrl") : part)));
    const used = modifiers.filter(([name]) => names.has(name));
    const keyName = key.length === 1 ? key.toUpperCase() : key;

    return {
        label: mac ? used.map(([, symbol]) => symbol).join("") + keyName : [...used.map(([name]) => name), keyName].join("+"),
        aria: [...used.map(([, , name]) => name), keyName].join("+"),
    };
}

/**
 * Get the index of the item to move to with a key in a list navigated with the keyboard
 *
 * The arrows move to the next or previous item (wrapping around), Home and End to the first and
 * last one
 *
 * @param key       Pressed key
 * @param index     Index of the current item
 * @param lastIndex Index of the last item
 *
 * @returns Index of the item, or `undefined` if the key does not move the focus
 */
export function getNextIndex(key: string, index: number, lastIndex: number) {
    switch (key) {
        case "ArrowRight":
            return index === lastIndex ? 0 : index + 1;
        case "ArrowLeft":
            return index === 0 ? lastIndex : index - 1;
        case "Home":
            return 0;
        case "End":
            return lastIndex;
    }
}
