/**
 * Serialize the fields of a form as a query string
 *
 * Fieldsets, disabled fields (also by a fieldset), buttons, file inputs, unchecked checkboxes and
 * radios and fields with `data-form-ignore="true"` are left out
 */
export function serializeForm(form: HTMLFormElement) {
    const serialized: string[] = [];

    const add = (name: string, value: string) => {
        serialized.push(`${encodeURIComponent(name)}=${encodeURIComponent(value)}`);
    };

    for (const field of Array.from(form.elements) as HTMLFormElement[]) {
        if (!isSerializable(field)) {
            continue;
        }

        if (field.type === "select-multiple") {
            for (const option of field.options) {
                if (option.selected) {
                    add(field.name, option.value);
                }
            }
        } else if (field.checked || (field.type !== "checkbox" && field.type !== "radio")) {
            add(field.name, field.value);
        }
    }

    return serialized.join("&");
}

/**
 * Return whether a field is sent with the form and is considered in its changes
 */
function isSerializable(field: HTMLFormElement) {
    return field.name && !isDisabled(field) && field.dataset.formIgnore !== "true" && !["fieldset", "file", "reset", "submit", "button"].includes(field.type);
}

/**
 * Return whether a field is disabled, also by a disabled fieldset
 *
 * As in browsers, the fields in the first legend of a disabled fieldset are not disabled by it
 */
function isDisabled(field: HTMLFormElement) {
    if (field.disabled) {
        return true;
    }

    for (let fieldset = field.closest("fieldset[disabled]"); fieldset !== null; fieldset = fieldset.parentElement?.closest("fieldset[disabled]") ?? null) {
        if (!fieldset.querySelector(":scope > legend")?.contains(field)) {
            return true;
        }
    }

    return false;
}

/**
 * Send a POST request with the CSRF token by submitting a form, so that the page follows the
 * answer of the server, e.g. a redirect or a file to download
 */
export function submitPostForm(uri: string, csrfToken: string) {
    const form = document.createElement("form");
    form.action = uri;
    form.method = "post";

    const input = document.createElement("input");
    input.type = "hidden";
    input.name = "csrf-token";
    input.value = csrfToken;

    form.appendChild(input);
    document.body.appendChild(form);
    form.submit();
    document.body.removeChild(form);
}

/**
 * Focus an element, or an editor, unless another element already has the focus
 */
export function focusIfIdle(element: { focus(): void }) {
    if (!document.activeElement || document.activeElement === document.body) {
        element.focus();
    }
}
