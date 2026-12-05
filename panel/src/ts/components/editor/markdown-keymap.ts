import { chainCommands, exitCode } from "prosemirror-commands";
import { redo, undo } from "prosemirror-history";
import { undoInputRule } from "prosemirror-inputrules";
import type { Schema } from "prosemirror-model";
import { splitListItem } from "prosemirror-schema-list";
import type { Command } from "prosemirror-state";
import { isMac } from "../../utils/keyboard";
import { insertLink, toggleFormat } from "./markdown-commands";
import { exitHtmlBlock } from "./markdown-html";
import { codeFenceCommand } from "./markdown-input-rules";

/**
 * Build the keymap of the editor
 *
 * The shortcuts are only Cmd (Ctrl) with letters, which work the same on every keyboard layout,
 * besides the keys editing the text (Enter, Shift+Enter, Backspace). Letters are bound lowercase
 * only: prosemirror-keymap falls back to the key code when a modifier is held, so the shortcuts
 * work also with Caps Lock
 *
 * @param mapKeys Keys to rename, or to disable with `false`
 */
export function buildKeymap(schema: Schema, mapKeys?: { [key: string]: false | string }) {
    const keys: { [key: string]: Command } = {};

    /**
     * Bind a command to a key
     */
    function bind(key: string, cmd: Command) {
        if (mapKeys) {
            const mapped = mapKeys[key];
            if (mapped === false) {
                return;
            }
            if (mapped) {
                key = mapped;
            }
        }
        keys[key] = cmd;
    }

    bind("Mod-z", undo);
    bind("Shift-Mod-z", redo);
    bind("Backspace", undoInputRule);
    if (!isMac) {
        bind("Mod-y", redo);
    }

    if (schema.marks.strong) {
        bind("Mod-b", toggleFormat(schema.marks.strong));
    }
    if (schema.marks.em) {
        bind("Mod-i", toggleFormat(schema.marks.em));
    }
    if (schema.marks.code) {
        bind("Mod-e", toggleFormat(schema.marks.code));
    }
    if (schema.marks.link) {
        bind("Mod-k", insertLink);
    }

    if (schema.nodes.hard_break) {
        const br = schema.nodes.hard_break;
        const cmd = chainCommands(exitCode, (state, dispatch) => {
            if (dispatch) {
                dispatch(state.tr.replaceSelectionWith(br.create()).scrollIntoView());
            }
            return true;
        });
        bind("Mod-Enter", cmd);
        bind("Shift-Enter", cmd);
        if (isMac) {
            bind("Ctrl-Enter", cmd);
        }
    }
    const enter: Command[] = [];
    if (schema.nodes.code_block) {
        enter.push(codeFenceCommand(schema.nodes.code_block));
    }
    if (schema.nodes.html_block) {
        enter.push(exitHtmlBlock);
    }
    if (schema.nodes.list_item) {
        enter.push(splitListItem(schema.nodes.list_item));
    }
    if (enter.length > 0) {
        bind("Enter", chainCommands(...enter));
    }

    return keys;
}
