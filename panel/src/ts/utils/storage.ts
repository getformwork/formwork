/**
 * Storage of the values: the local one, kept until it is cleared, or the one of the session, kept
 * while the tab is open, also when the page is reloaded
 */
type StorageArea = "local" | "session";

/**
 * Get a storage of the window
 */
const getStorage = (area: StorageArea) => (area === "session" ? window.sessionStorage : window.localStorage);

/**
 * Read a value of a storage, the local one by default, or `null` if it is missing or the storage
 * is not available
 */
export function readStorage(key: string, area: StorageArea = "local") {
    try {
        return getStorage(area).getItem(key);
    } catch {
        // The access to the storage may be denied, e.g. by the privacy settings
        return null;
    }
}

/**
 * Write a value to a storage, the local one by default, or remove it if `null`, if the storage is
 * available
 */
export function writeStorage(key: string, value: string | null, area: StorageArea = "local") {
    try {
        if (value === null) {
            getStorage(area).removeItem(key);
        } else {
            getStorage(area).setItem(key, value);
        }
    } catch {
        // The access to the storage may be denied, e.g. by the privacy settings
    }
}
