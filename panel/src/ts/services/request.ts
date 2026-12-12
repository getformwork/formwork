import type { NotificationType } from "../components/ui/notification";
import { app } from "./app";

/**
 * Represents the JSON response of the panel
 *
 * @since 2.4.0
 */
export interface PanelResponse<Data = unknown> {
    status: NotificationType;
    message: string;
    code?: number | string;
    /**
     * Data of the response
     */
    data: Data;
}

/**
 * Holds the options of a request
 */
interface RequestOptions {
    method: string;
    url: string;
    data: Record<string, string | undefined> | FormData | URLSearchParams | Blob;
    headers: Record<string, string>;
}

const defaultOptions: RequestOptions = {
    method: "GET",
    url: "",
    data: {},
    headers: {},
};

/**
 * Sends an XHR request to the panel
 *
 * The request asks for a JSON response with the `Accept` header and is marked as XHR with the
 * `X-Requested-With` header, unless the given headers set them. The callback receives the JSON
 * response, or an error response if the request fails
 */
export class Request<Data = unknown> {
    constructor(userOptions: Partial<RequestOptions>, callback: (response: PanelResponse<Data>, request: XMLHttpRequest) => void) {
        const request = new XMLHttpRequest();

        const options: RequestOptions = Object.assign({}, defaultOptions, userOptions);

        options.headers = { Accept: "application/json", "X-Requested-With": "XMLHttpRequest", ...options.headers };

        request.open(options.method, options.url, true);

        for (const key in options.headers) {
            request.setRequestHeader(key, options.headers[key]);
        }

        switch (true) {
            case options.data instanceof FormData:
            case options.data instanceof URLSearchParams:
            case options.data instanceof Blob:
                request.send(options.data);
                break;

            default:
                // Undefined values would be sent as the string "undefined"
                request.send(new URLSearchParams(Object.entries(options.data).filter((entry): entry is [string, string] => entry[1] !== undefined)));
                break;
        }

        if (typeof callback === "function") {
            const handler = () => {
                let response: PanelResponse<Data>;

                try {
                    response = JSON.parse(request.response);
                } catch {
                    // Network errors and non-JSON responses
                    response = { status: "error", message: request.statusText || "The request failed", data: {} as Data };
                }

                callback(response, request);
            };
            request.onload = handler;
            request.onerror = handler;
        }
    }

    /**
     * Send a GET request
     *
     * @param data     Data to send as query parameters of the URL
     * @param callback Function called with the response
     *
     * @since 2.5.0
     */
    static get<Data = unknown>(url: string, data: Record<string, string | undefined>, callback: (response: PanelResponse<Data>, request: XMLHttpRequest) => void) {
        // Undefined values would be sent as the string "undefined"
        const query = new URLSearchParams(Object.entries(data).filter((entry): entry is [string, string] => entry[1] !== undefined)).toString();

        if (query) {
            url += (url.includes("?") ? "&" : "?") + query;
        }

        return new Request<Data>({ method: "GET", url }, callback);
    }

    /**
     * Send a POST request with the CSRF token of the page
     *
     * @param data     Data to send, the CSRF token is added to it
     * @param callback Function called with the response
     *
     * @since 2.5.0
     */
    static post<Data = unknown>(url: string, data: Record<string, string | undefined> | FormData, callback: (response: PanelResponse<Data>, request: XMLHttpRequest) => void) {
        const token = app.config.csrfToken as string;

        if (data instanceof FormData) {
            data.append("csrf-token", token);
        } else {
            data = { ...data, "csrf-token": token };
        }

        return new Request<Data>({ method: "POST", url, data }, callback);
    }
}
