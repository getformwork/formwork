import "../../environment/dom";
import assert from "node:assert/strict";
import { afterEach, beforeEach, describe, mock, test } from "node:test";
import { app } from "../../../src/ts/services/app";
import { confirmDeletion } from "../../../src/ts/views/deletions";
import { answerConfirmation, confirmationMessage, confirmationStrings, resetModals, setTranslation } from "../../helpers/panel";

beforeEach(() => {
    app.config.csrfToken = "token";
    setTranslation({ ...confirmationStrings, "panel.pages.deletePage": "Delete page", "panel.pages.deletePage.prompt": "Delete the page?" });
});

afterEach(() => {
    resetModals();
});

/**
 * Add the action to delete a page, as the panel renders it, calling the function of its command
 */
function makePage() {
    document.body.innerHTML = '<button type="button" id="delete" data-command="deletePage" data-action="/panel/pages/about/delete/">Delete</button>';
    const button = document.getElementById("delete") as HTMLElement;
    button.addEventListener("click", () => confirmDeletion("panel.pages.deletePage")(button));
}

describe("confirmDeletion", () => {
    test("asks for a confirmation with the strings of the command", () => {
        makePage();
        (document.getElementById("delete") as HTMLElement).click();
        assert.equal(document.querySelector("#confirmModal .caption")?.textContent, "Delete page");
        assert.equal(confirmationMessage(), "Delete the page?");
        assert.equal(document.querySelector("#confirmModal [data-command=confirm]")?.textContent?.trim(), "Delete");
    });

    test("sends the request to the action once confirmed", async (t) => {
        const actions: (string | null)[] = [];
        t.mock.method(HTMLFormElement.prototype, "submit", function (this: HTMLFormElement) {
            actions.push(this.getAttribute("action"));
        });
        makePage();
        (document.getElementById("delete") as HTMLElement).click();
        await answerConfirmation();
        assert.deepEqual(actions, ["/panel/pages/about/delete/"]);
    });

    test("sends no request when not confirmed", async (t) => {
        const submit = t.mock.method(HTMLFormElement.prototype, "submit", mock.fn());
        makePage();
        (document.getElementById("delete") as HTMLElement).click();
        await answerConfirmation(false);
        assert.equal(submit.mock.callCount(), 0);
    });
});
