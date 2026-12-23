import "../../environment/dom";
import assert from "node:assert/strict";
import { beforeEach, describe, mock, test } from "node:test";
import { Form } from "../../../src/ts/services/form";
import { answerConfirmation, confirmationMessage, confirmationStrings, isConfirming, leavePage, setTranslation } from "../../helpers/panel";

beforeEach(() => {
    setTranslation({ ...confirmationStrings, "panel.pages.changes.detected": "Changes detected", "panel.pages.changes.detected.prompt": "Leave the page?" });
});

/**
 * Make a form in the document with the given HTML
 */
function makeForm(html: string, options = {}) {
    document.body.insertAdjacentHTML("beforeend", `<form data-form="test">${html}</form>`);
    return new Form(document.querySelector("form") as HTMLFormElement, options);
}

const input = (id: string) => document.getElementById(id) as HTMLInputElement;

/**
 * Click a link with the given modifiers and return whether following it was prevented
 */
function clickLink(id: string, init: MouseEventInit = {}) {
    const event = new MouseEvent("click", { bubbles: true, cancelable: true, ...init });
    document.getElementById(id)?.dispatchEvent(event);
    return event.defaultPrevented;
}

describe("Form", () => {
    describe("inputs", () => {
        test("loads the named native fields", () => {
            const form = makeForm('<input name="foo" value="bar"><select name="baz"><option value="qux"></option></select><textarea name="text"></textarea><input value="unnamed">');
            assert.deepEqual(Object.keys(form.inputs), ["foo", "baz", "text"]);
            assert.equal(form.inputs.foo.value, "bar");
        });

        test("returns the last input of fields with the same name", () => {
            const form = makeForm('<input id="first" name="foo"><input id="second" name="foo">');
            assert.equal(form.inputs.foo.element.id, "second");
            assert.equal(form.formInputs.length, 2);
        });
    });

    describe("autofocus", () => {
        const wrap = (html: string) => `<div class="form-input-wrap">${html}</div>`;

        test("focuses the input with the attribute", () => {
            makeForm('<input name="foo"><input id="bar" name="bar" autofocus>');
            assert.ok(document.activeElement === input("bar"));
        });

        test("does not focus any input without the attribute", () => {
            makeForm('<input name="foo">');
            assert.ok(document.activeElement === document.body);
        });

        test("does not focus disabled inputs", () => {
            makeForm('<input name="foo" autofocus disabled>');
            assert.ok(document.activeElement === document.body);
        });

        test("keeps the focus on the element that already has it", () => {
            document.body.innerHTML = '<input id="other">';
            input("other").focus();
            makeForm('<input name="foo" autofocus>');
            assert.ok(document.activeElement === input("other"));
        });

        test("focuses the text field replacing a select", () => {
            makeForm(wrap('<select class="form-select" id="foo" name="foo" autofocus><option value="a">A</option></select>'));
            assert.equal(input("foo").getAttribute("role"), "combobox");
            assert.ok(document.activeElement === input("foo"));
            assert.equal(document.querySelectorAll("[autofocus]").length, 1);
        });

        test("focuses the text field of the tags", () => {
            makeForm(wrap('<input class="form-input form-input-tags" id="foo" name="foo" autofocus>'));
            assert.ok(input("foo").closest(".form-input-tags-wrap"));
            assert.ok(document.activeElement === input("foo"));
            assert.equal(document.querySelectorAll("[autofocus]").length, 1);
        });

        test("focuses the first interval of a duration", () => {
            makeForm(wrap('<input class="form-input form-input-duration" type="number" id="foo" name="foo" data-intervals="hours, minutes" autofocus>'));
            assert.ok(document.activeElement === input("foo.hours"));
            assert.equal(document.querySelectorAll("[autofocus]").length, 1);
        });

        test("does not copy the attribute to duplicated inputs", () => {
            const form = makeForm(`${wrap('<input id="foo" name="foo" autofocus>')}<div id="target"></div>`);
            form.duplicateInput(input("foo"), document.getElementById("target") as HTMLElement);
            assert.equal(document.querySelectorAll("#target input").length, 1);
            assert.equal(document.querySelectorAll("[autofocus]").length, 1);
        });
    });

    describe("changes", () => {
        test("is unchanged when loaded", () => {
            assert.equal(makeForm('<input name="foo" value="bar">').hasChanged(), false);
        });

        test("detects changed values", () => {
            const form = makeForm('<input id="foo" name="foo" value="bar">');
            input("foo").value = "baz";
            assert.equal(form.hasChanged(), true);
        });

        test("is unchanged when the values are restored", () => {
            const form = makeForm('<input id="foo" name="foo" value="bar">');
            input("foo").value = "baz";
            input("foo").value = "bar";
            assert.equal(form.hasChanged(), false);
        });

        test("detects selected files, unless asked to ignore them", () => {
            const form = makeForm('<input type="text" name="foo">');
            const fileInput = document.createElement("input");
            fileInput.type = "file";
            Object.defineProperty(fileInput, "files", { value: [new File(["Hello"], "file.txt")] });
            form.element.append(fileInput);
            assert.equal(form.hasChanged(), true);
            assert.equal(form.hasChanged(false), false);
        });

        test("updates the changed state shortly after the last input", (t) => {
            t.mock.timers.enable({ apis: ["setTimeout"] });
            const form = makeForm('<input id="foo" name="foo" value="bar">');
            input("foo").value = "baz";
            input("foo").dispatchEvent(new Event("input", { bubbles: true }));
            t.mock.timers.tick(499);
            assert.equal(form.changed.value, false);
            t.mock.timers.tick(1);
            assert.equal(form.changed.value, true);
        });
    });

    describe("leaving the page", () => {
        test("asks for confirmation with unsaved changes", () => {
            makeForm('<input id="foo" name="foo" value="bar">');
            assert.equal(leavePage(), false);
            input("foo").value = "baz";
            assert.equal(leavePage(), true);
        });

        test("does not ask for confirmation once submitted", () => {
            const form = makeForm('<input id="foo" name="foo" value="bar">');
            input("foo").value = "baz";
            form.element.dispatchEvent(new Event("submit"));
            assert.equal(leavePage(), false);
        });

        test("does not ask for confirmation when disabled", () => {
            makeForm('<input id="foo" name="foo" value="bar">', { preventUnloadOnChanges: false });
            input("foo").value = "baz";
            assert.equal(leavePage(), false);
        });

        test("confirms following links with unsaved changes with the modal", () => {
            document.body.innerHTML = '<a id="link" href="/panel/pages/">Pages</a>';
            makeForm('<input id="foo" name="foo" value="bar">');

            assert.equal(clickLink("link"), false);
            assert.equal(isConfirming(), false);

            input("foo").value = "baz";
            assert.equal(clickLink("link"), true);
            assert.equal(isConfirming(), true);
            assert.equal(confirmationMessage(), "Leave the page?");
        });

        test("allows leaving once confirmed", async () => {
            document.body.innerHTML = '<a id="link" href="/panel/pages/">Pages</a>';
            makeForm('<input id="foo" name="foo" value="bar">');
            input("foo").value = "baz";
            clickLink("link");
            await answerConfirmation();
            assert.equal(leavePage(), false);
        });

        test("stays on the page when leaving is not confirmed", async () => {
            document.body.innerHTML = '<a id="link" href="/panel/pages/">Pages</a>';
            makeForm('<input id="foo" name="foo" value="bar">');
            input("foo").value = "baz";
            clickLink("link");
            await answerConfirmation(false);
            assert.equal(leavePage(), true);
        });

        test("does not confirm links not leaving the page", () => {
            document.body.innerHTML = `
                <a id="fragment" href="#foo">Fragment</a>
                <a id="blank" href="/panel/" target="_blank">Blank</a>
                <a id="frame" href="/panel/" target="formwork-preview">Preview</a>
                <div class="editor-wrap"><a id="editor" href="/panel/">Editor</a></div>
            `;
            makeForm('<input id="foo" name="foo" value="bar">');
            input("foo").value = "baz";
            for (const id of ["fragment", "blank", "frame", "editor"]) {
                assert.equal(clickLink(id), false, id);
            }
            assert.equal(isConfirming(), false);
        });

        test("does not confirm links opened in a new tab or window", () => {
            document.body.innerHTML = '<a id="link" href="/panel/pages/">Pages</a>';
            makeForm('<input id="foo" name="foo" value="bar">');
            input("foo").value = "baz";
            for (const modifier of ["ctrlKey", "metaKey", "shiftKey", "altKey"]) {
                assert.equal(clickLink("link", { [modifier]: true }), false, modifier);
            }
            assert.equal(clickLink("link", { button: 1 }), false, "middle button");
            assert.equal(isConfirming(), false);
        });
    });

    describe("removeInputs", () => {
        test("removes the inputs of the elements inside a parent", () => {
            const form = makeForm('<input name="foo"><div id="parent"><input name="bar"><div><input name="baz"></div></div>');
            form.removeInputs(document.getElementById("parent") as HTMLElement);
            assert.deepEqual(Object.keys(form.inputs), ["foo"]);
        });

        test("removes the input of the parent itself", () => {
            const form = makeForm('<input id="foo" name="foo"><input name="bar">');
            form.removeInputs(input("foo"));
            assert.deepEqual(Object.keys(form.inputs), ["bar"]);
        });
    });

    describe("behaviors", () => {
        test("clears a date with its reset button", () => {
            setTranslation();
            const form = makeForm('<div class="form-input-wrap"><input type="text" class="form-input form-input-date" id="date" name="date" value="2024-01-15T10:30" data-time="false"><button type="button" id="reset" class="form-input-action" data-reset="date"></button></div>');
            assert.equal(form.inputs.date.value, "2024-01-15T10:30:00");
            input("reset").click();
            assert.equal(input("date").value, "");
            assert.equal(form.inputs.date.value, "");
        });

        test("clears a field with its reset button", () => {
            const form = makeForm('<input id="foo" name="foo" value="bar"><button type="button" id="reset" class="form-input-action" data-reset="foo"></button>');
            const change = mock.fn();
            form.element.addEventListener("change", change);
            input("reset").click();
            assert.equal(input("foo").value, "");
            assert.equal(change.mock.callCount(), 1);
        });

        test("enables the fields of a checkbox while it is checked", () => {
            makeForm('<input type="checkbox" id="toggle" data-enable="foo,bar"><input name="foo" disabled><input name="bar" disabled><input name="baz" disabled>');
            input("toggle").click();
            assert.deepEqual(
                Array.from(document.querySelectorAll("input[name]"), (element) => (element as HTMLInputElement).disabled),
                [false, false, true],
            );
            input("toggle").click();
            assert.deepEqual(
                Array.from(document.querySelectorAll("input[name]"), (element) => (element as HTMLInputElement).disabled),
                [true, true, true],
            );
        });
    });

    describe("duplicateInput", () => {
        test("appends an empty copy of the input with a new id", () => {
            const form = makeForm('<input id="foo" name="foo" value="bar"><div id="target"></div>');
            form.duplicateInput(input("foo"), document.getElementById("target") as HTMLElement);
            const copy = document.querySelector("#target input") as HTMLInputElement;
            assert.equal(copy.name, "foo");
            assert.equal(copy.value, "");
            assert.notEqual(copy.id, "foo");
            assert.equal(input("foo").value, "bar");
        });

        test("unchecks copies of checkboxes", () => {
            const form = makeForm('<input type="checkbox" id="foo" name="foo" checked><div id="target"></div>');
            form.duplicateInput(input("foo"), document.getElementById("target") as HTMLElement);
            assert.equal((document.querySelector("#target input") as HTMLInputElement).checked, false);
        });

        test("loads the copy as an input of the form", () => {
            const form = makeForm('<input id="foo" name="foo" value="bar"><div id="target"></div>');
            form.duplicateInput(input("foo"), document.getElementById("target") as HTMLElement);
            assert.equal(form.formInputs.length, 2);
            assert.ok(form.inputs.foo.element === document.querySelector("#target input"));
        });

        test("copies the wrap of the input with its actions, description and icon", () => {
            const form = makeForm(`
                <div class="form-input-wrap" id="wrap">
                    <span class="form-input-icon"></span>
                    <input id="foo" name="foo" value="bar">
                    <button type="button" class="form-input-action"></button>
                    <div class="form-input-description"></div>
                    <div class="other"></div>
                </div>
                <div id="target"></div>
            `);
            form.duplicateInput(input("foo"), document.getElementById("target") as HTMLElement);
            const copy = document.querySelector("#target .form-input-wrap") as HTMLElement;
            assert.deepEqual(
                Array.from(copy.children, (child) => child.className || child.tagName.toLowerCase()),
                ["form-input-icon", "input", "form-input-action", "form-input-description"],
            );
            assert.notEqual(copy.id, "");
        });

        test("preserves the labels of the input", () => {
            const form = makeForm('<label for="foo">Foo</label><div class="form-input-wrap"><input id="foo" name="foo" value="bar"></div><div id="target"></div>');
            form.duplicateInput(input("foo"), document.getElementById("target") as HTMLElement);
            assert.equal((document.querySelector("label") as HTMLLabelElement).htmlFor, "foo");
        });
    });
});
