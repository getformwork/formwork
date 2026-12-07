import type { Attrs, MarkType, NodeType } from "prosemirror-model";
import type { Command, EditorState } from "prosemirror-state";
import { NodeSelection, Plugin } from "prosemirror-state";
import type { EditorView } from "prosemirror-view";
import { app } from "../../services/app";
import { $$ } from "../../utils/selectors";
import { insertCodeBlock, insertHorizontalRule, insertImage, insertLink, isInCodeBlock, isMarkActive, redo, setBlockType, sinkListItem, toggleFormat, undo, wrapIn } from "./markdown-commands";
import { decreaseIndent, isInList, toggleList } from "./markdown-lists";
import { schema } from "./markdown-schema";
import { insertTable } from "./markdown-tables";
import type { Toolbar } from "./toolbar";

/**
 * Describes an item of the toolbar
 */
interface MenuItem {
    command: Command;
    /**
     * Get whether the item is active, like the button of the list around the cursor
     */
    active?: (state: EditorState) => boolean;
    dom: HTMLElement;
    mark?: MarkType;
    node?: NodeType;
    dropdown?: string;
    name?: string;
    group?: string;
}

/**
 * Manages the buttons of the Markdown editor in the toolbar
 */
class MenuView {
    items: MenuItem[];
    editorView: EditorView;
    dom: HTMLElement;
    dropdowns: { [name: string]: HTMLElement };
    toolbar: Toolbar;

    /**
     * Update the items when the focus enters or leaves the editor or the toolbar: when it moves
     * between them, the items are updated again once it is in
     */
    private readonly handleFocusChange = () => this.update();

    constructor(id: string, items: MenuItem[], editorView: EditorView, toolbar: Toolbar) {
        this.items = items;
        this.editorView = editorView;
        this.toolbar = toolbar;

        this.dom = document.createElement("div");

        this.dropdowns = {};

        let currentGroup: string | undefined;

        // Each group is wrapped on the next line as a whole, with the separator after it, and split
        // only if it does not fit
        let groupElement = this.dom;

        items.forEach(({ dom, dropdown, group }, index) => {
            if (index === 0 || group !== currentGroup) {
                if (index > 0) {
                    const separator = document.createElement("div");
                    separator.className = "separator";
                    groupElement.appendChild(separator);
                }

                groupElement = document.createElement("div");
                groupElement.className = "toolbar-group";
                this.dom.appendChild(groupElement);
            }

            currentGroup = group;

            let target = groupElement;

            if (dropdown) {
                if (!(dropdown in this.dropdowns)) {
                    const el = createDropdown(`${id}-${dropdown}`);
                    this.dropdowns[dropdown] = el;
                    target.appendChild(el);
                }
                target = this.dropdowns[dropdown].querySelector(".dropdown-menu") as HTMLElement;
            }

            target.appendChild(dom);
        });

        toolbar.add(this.dom, "afterbegin");

        this.update();

        toolbar.element.addEventListener("focusin", this.handleFocusChange);
        toolbar.element.addEventListener("focusout", this.handleFocusChange);
        editorView.dom.addEventListener("focusin", this.handleFocusChange);
        editorView.dom.addEventListener("focusout", this.handleFocusChange);

        // The focus goes back to the editor only for the items, the button of a menu keeps it
        // so that the menu can be used with the keyboard
        this.dom.addEventListener("click", (e) => {
            const item = items.find(({ dom }) => dom.contains(e.target as HTMLElement));

            if (item) {
                e.preventDefault();
                editorView.focus();
                item.command(editorView.state, editorView.dispatch, editorView);
            }
        });
    }

    /**
     * Update the state of the items
     *
     * The items are shown as active only while the editor or the toolbar has the focus
     */
    update() {
        const state = this.editorView.state;
        const editable = this.editorView.props.editable ? this.editorView.props.editable(state) : true;
        const focused = this.editorView.hasFocus() || this.toolbar.element.contains(document.activeElement);

        // Menus already showing the type of the block
        const labelled = new Set<string>();

        this.items.forEach(({ command, active, dom, mark, dropdown, name, node }) => {
            // The state of the items is shown also when the editor is read-only
            const applicable = command(state, undefined, this.editorView);

            let isActive = false;

            if (dom instanceof HTMLButtonElement) {
                dom.disabled = !(editable && applicable);
            }

            if (dropdown && name) {
                const btn = this.dropdowns[dropdown].querySelector(".dropdown-button") as HTMLButtonElement;
                btn.disabled = !editable;
                // The first type that cannot be set is the current one: in the cells of a table,
                // where only paragraphs are allowed, no type can be set
                const current = !applicable && !labelled.has(dropdown);
                if (current) {
                    btn.textContent = name;
                    labelled.add(dropdown);
                }
                isActive = current;
            }

            if (applicable && node) {
                isActive = state.selection instanceof NodeSelection && state.selection.node.type === node;
            }

            if (applicable && mark) {
                isActive = isMarkActive(state, mark);
            }

            if (active) {
                isActive = active(state);
            }

            dom.classList.toggle("is-active", focused && isActive);
        });
    }

    /**
     * Remove the buttons from the toolbar
     */
    destroy() {
        this.toolbar.element.removeEventListener("focusin", this.handleFocusChange);
        this.toolbar.element.removeEventListener("focusout", this.handleFocusChange);
        this.editorView.dom.removeEventListener("focusin", this.handleFocusChange);
        this.editorView.dom.removeEventListener("focusout", this.handleFocusChange);
        this.toolbar.remove(this.dom);
    }
}

let modalsInitialized = false;

/**
 * Get the plugin that adds the buttons of the editor to a toolbar
 *
 * @param id Id of the editor
 */
export function menuPlugin(id: string, toolbar: Toolbar) {
    if (!modalsInitialized) {
        initModals();
        modalsInitialized = true;
    }

    const items = createMenuItems(toolbar);

    return new Plugin({
        view(editorView: EditorView) {
            return new MenuView(id, items, editorView, toolbar);
        },
    });
}

/**
 * Create the items of the toolbar: the block type menu, the formatting and block buttons, the
 * media buttons, undo and redo
 *
 * The shortcuts shown by the buttons are those of the keymap of the editor (`buildKeymap()`)
 */
function createMenuItems(toolbar: Toolbar): MenuItem[] {
    const t = (key: string, defaultValue: string) => app.translation.get(key, defaultValue);

    const { nodes, marks } = schema;

    // Items of the menu to choose the type of the block
    const blockType = { dropdown: "editor-level", group: "style" };

    // Code blocks have their own button, so their type is not changed with the menu, as in tables
    const setType =
        (nodeType: NodeType, attrs?: Attrs): Command =>
        (state, dispatch) =>
            !isInCodeBlock(state) && setBlockType(nodeType, attrs)(state, dispatch);

    const headings = [1, 2, 3, 4, 5, 6].map((level): MenuItem => {
        const name = t(`panel.editor.heading${level}`, `Heading ${level}`);

        return {
            ...blockType,
            name,
            command: setType(nodes.heading, { level }),
            dom: createMenuItem(`<span class="h${level}">${name}</span>`),
        };
    });

    return [
        {
            ...blockType,
            name: t("panel.editor.paragraph", "Paragraph"),
            command: setType(nodes.paragraph),
            dom: createMenuItem(t("panel.editor.paragraph", "Paragraph")),
        },
        ...headings,
        {
            mark: marks.strong,
            command: toggleFormat(marks.strong),
            dom: toolbar.createButton("bold", t("panel.editor.bold", "Bold"), "Mod-b"),
            group: "style",
        },
        {
            mark: marks.em,
            command: toggleFormat(marks.em),
            dom: toolbar.createButton("italic", t("panel.editor.italic", "Italic"), "Mod-i"),
            group: "style",
        },
        {
            mark: marks.code,
            command: toggleFormat(marks.code),
            dom: toolbar.createButton("code", t("panel.editor.code", "Code"), "Mod-e"),
            group: "style",
        },
        {
            command: toggleList(nodes.bullet_list),
            active: (state) => isInList(state, nodes.bullet_list),
            dom: toolbar.createButton("listUnordered", t("panel.editor.bulletList", "Bullet list")),
            group: "blocks",
        },
        {
            command: toggleList(nodes.ordered_list),
            active: (state) => isInList(state, nodes.ordered_list),
            dom: toolbar.createButton("listOrdered", t("panel.editor.numberedList", "Numbered list")),
            group: "blocks",
        },
        {
            node: nodes.blockquote,
            command: wrapIn(nodes.blockquote),
            dom: toolbar.createButton("blockquote", t("panel.editor.quote", "Quote")),
            group: "blocks",
        },
        {
            command: decreaseIndent,
            dom: toolbar.createButton("indentDecrease", t("panel.editor.decreaseIndent", "Decrease indent")),
            group: "blocks",
        },
        {
            command: sinkListItem(nodes.list_item),
            dom: toolbar.createButton("indentIncrease", t("panel.editor.increaseIndent", "Increase indent")),
            group: "blocks",
        },
        {
            node: nodes.image,
            command: insertImage,
            dom: toolbar.createButton("image", t("panel.editor.image", "Image")),
            group: "media",
        },
        {
            mark: marks.link,
            command: insertLink,
            dom: toolbar.createButton("link", t("panel.editor.link", "Link"), "Mod-k"),
            group: "media",
        },
        {
            command: insertCodeBlock,
            dom: toolbar.createButton("codeBlock", t("panel.editor.codeBlock", "Code block")),
            group: "media",
        },
        {
            command: insertTable,
            dom: toolbar.createButton("table", t("panel.editor.table", "Table")),
            group: "media",
        },
        {
            command: insertHorizontalRule,
            dom: toolbar.createButton("horizontalLine", t("panel.editor.horizontalRule", "Horizontal line")),
            group: "media",
        },
        {
            command: undo,
            dom: toolbar.createButton("undo", t("panel.editor.undo", "Undo"), "Mod-z"),
        },
        {
            command: redo,
            dom: toolbar.createButton("redo", t("panel.editor.redo", "Redo"), "Shift-Mod-z"),
        },
    ];
}

/**
 * Create an item of a toolbar menu
 *
 * @param text Content of the item, as HTML
 */
function createMenuItem(text: string) {
    const item = document.createElement("button");
    item.type = "button";
    item.className = "dropdown-item";
    item.innerHTML = text;
    return item;
}

/**
 * Create a toolbar menu
 *
 * @param id Id of the menu
 */
function createDropdown(id: string) {
    const dropdown = document.createElement("div");
    dropdown.className = "dropdown";

    const btn = document.createElement("button");
    btn.type = "button";
    btn.classList.add("button", "toolbar-button", "dropdown-button", "caret");
    btn.dataset.dropdown = `dropdown-${id}`;

    dropdown.appendChild(btn);

    const menu = document.createElement("div");
    menu.className = "dropdown-menu";
    menu.id = `dropdown-${id}`;

    dropdown.appendChild(menu);

    return dropdown;
}

/**
 * Confirm the link modal with Enter
 */
function initModals() {
    const { linkModal } = app.modals;

    $$('[id="linkModal.text"], [id="linkModal.uri"]', linkModal.element).forEach((input) => {
        input.addEventListener("keydown", (event) => {
            if (event.key === "Enter") {
                linkModal.triggerCommand("insert-link");
                event.preventDefault();
            }
        });
    });
}
