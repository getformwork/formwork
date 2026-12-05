import { closeHistory } from "prosemirror-history";
import { ellipsis, InputRule, smartQuotes, textblockTypeInputRule, wrappingInputRule } from "prosemirror-inputrules";
import type { MarkType, NodeType, Schema } from "prosemirror-model";
import type { Command, EditorState, TextSelection, Transaction } from "prosemirror-state";
import { Plugin, Selection } from "prosemirror-state";
import type { EditorView } from "prosemirror-view";
import { isHtmlTag, markdownParser } from "./markdown-schema";

/**
 * Describes the properties of the input rules that their type leaves out
 */
interface InputRuleProperties {
    match: RegExp;
    handler: (state: EditorState, match: RegExpMatchArray, start: number, end: number, text: string) => Transaction | null;
    undoable: boolean;
    inCode: boolean | "only";
    inCodeMark: boolean;
}

/**
 * Maximum length of the text before the cursor matched by the input rules
 */
const MAX_MATCH = 500;

/**
 * Language of a code block after three backticks
 */
const CODE_FENCE_LANGUAGE = "([^\\s`]*)";

/**
 * Apply the first input rule matching the text typed in an editor, returning whether one matched
 *
 * Unlike the plugin of prosemirror-inputrules, the typed text is inserted before applying the rule,
 * which is a step of the history of its own: undoing it leaves the text as it was typed
 */
function runInputRules(view: EditorView, from: number, to: number, text: string, rules: InputRuleProperties[], plugin: Plugin) {
    if (view.composing) {
        return false;
    }

    const { state } = view;
    const $from = state.doc.resolve(from);
    const textBefore = $from.parent.textBetween(Math.max(0, $from.parentOffset - MAX_MATCH), $from.parentOffset, null, "￼") + text;
    const marks = (from === state.selection.from && to === state.selection.to && state.storedMarks) || (from === to ? $from.marks() : ($from.marksAcross(state.doc.resolve(to)) ?? []));
    const inCodeMark = (start: number) => {
        let found = marks.some((mark) => mark.type.spec.code);
        state.doc.nodesBetween(start, from, (node) => {
            found ||= node.isInline && node.marks.some((mark) => mark.type.spec.code);
        });
        return found;
    };

    const end = from + text.length;
    const matches = rules.flatMap((rule) => {
        const inCode = $from.parent.type.spec.code ? rule.inCode : rule.inCode !== "only";
        const match = inCode ? rule.match.exec(textBefore) : null;
        if (!match || match[0].length < text.length || (!rule.inCodeMark && inCodeMark(end - match[0].length))) {
            return [];
        }
        return [{ rule, match }];
    });

    if (matches.length === 0) {
        return false;
    }

    if (text) {
        view.dispatch(state.tr.insertText(text, from, to));
    }

    for (const { rule, match } of matches) {
        const tr = rule.handler(view.state, match, end - match[0].length, end, "");
        if (tr) {
            // The rule is undone on its own, and by Backspace with `undoInputRule()`
            closeHistory(tr);
            if (rule.undoable) {
                tr.setMeta(plugin, { transform: tr, from: end, to: end, text: "" });
            }
            view.dispatch(tr);
            break;
        }
    }

    return true;
}

/**
 * Get the plugin applying input rules, undone as a step of the history of their own
 */
function inputRulesPlugin(rules: InputRule[]) {
    const properties = rules as unknown as InputRuleProperties[];

    const plugin: Plugin = new Plugin({
        state: {
            init: () => null,
            apply(tr, previous) {
                return tr.getMeta(plugin) ?? (tr.selectionSet || tr.docChanged ? null : previous);
            },
        },
        props: {
            handleTextInput: (view, from, to, text) => runInputRules(view, from, to, text, properties, plugin),
            handleDOMEvents: {
                compositionend(view) {
                    setTimeout(() => {
                        const { $cursor } = view.state.selection as TextSelection;
                        if ($cursor) {
                            runInputRules(view, $cursor.pos, $cursor.pos, "", properties, plugin);
                        }
                    });
                },
            },
        },
        // Lets `undoInputRule()` find the plugin
        isInputRules: true,
    });

    return plugin;
}

/**
 * Get an input rule that does not apply inside an HTML tag or the destination of a link being
 * typed, like `<div class="` or `[foo](https://example.test "`, where it would break them
 */
function outsideMarkup(rule: InputRule) {
    const { match, handler, undoable, inCode, inCodeMark } = rule as unknown as InputRuleProperties;
    return new InputRule(new RegExp(`(?<!<[A-Za-z][^<>]*|\\]\\([^()]*)(?:${match.source})`, match.flags), handler, { undoable, inCode, inCodeMark });
}

/**
 * Convert two hyphens to a dash, except at the beginning of a paragraph and after another hyphen,
 * where they may be part of a horizontal rule
 */
export const emDash = new InputRule(/(?<=[^-])--$/, "—", { inCodeMark: false });

/**
 * Convert the `> ` shortcut to a quote
 */
export function blockQuoteRule(nodeType: NodeType) {
    return wrappingInputRule(/^\s*>\s$/, nodeType);
}

/**
 * Convert the `1. ` and `1) ` shortcuts to a numbered list
 */
export function orderedListRule(nodeType: NodeType) {
    return wrappingInputRule(
        /^\s*(\d+)[.)]\s$/,
        nodeType,
        (match) => ({ order: +match[1] }),
        (match, node) => node.childCount + node.attrs.order === +match[1],
    );
}

/**
 * Convert the `- `, `+ ` and `* ` shortcuts to a bullet list
 */
export function bulletListRule(nodeType: NodeType) {
    return wrappingInputRule(/^\s*([-+*])\s$/, nodeType);
}

/**
 * Convert three backticks, optionally followed by a language, to a code block when a space is typed
 */
export function codeBlockRule(nodeType: NodeType) {
    return textblockTypeInputRule(new RegExp(`^\`\`\`${CODE_FENCE_LANGUAGE}\\s$`), nodeType, (match) => ({ params: match[1] }));
}

/**
 * Get the command converting three backticks, optionally followed by a language, to a code block
 * when Enter is pressed at the end of the paragraph
 */
export function codeFenceCommand(nodeType: NodeType): Command {
    return (state, dispatch) => {
        const { $from, empty } = state.selection;
        const match = new RegExp(`^\`\`\`${CODE_FENCE_LANGUAGE}$`).exec($from.parent.textContent);

        if (!empty || !match || $from.parent.type.spec.code || $from.parentOffset !== $from.parent.content.size) {
            return false;
        }

        if (!$from.node(-1).canReplaceWith($from.index(-1), $from.indexAfter(-1), nodeType)) {
            return false;
        }

        if (dispatch) {
            const start = $from.start();
            dispatch(state.tr.delete(start, $from.pos).setBlockType(start, start, nodeType, { params: match[1] }).scrollIntoView());
        }

        return true;
    };
}

/**
 * Mark an HTML tag, like `<kbd>`, as raw HTML when its closing `>` is typed: undoing it leaves the
 * tag as text, which is escaped
 */
export function htmlTagRule(markType: MarkType) {
    return new InputRule(/<[^<>]+>$/, (state, match, start, end) => (isHtmlTag(match[0]) ? state.tr.addMark(start, end, markType.create()) : null), { inCodeMark: false });
}

/**
 * Convert the `#` shortcuts to a heading
 *
 * @param maxLevel Maximum level of the heading
 */
export function headingRule(nodeType: NodeType, maxLevel: number) {
    return textblockTypeInputRule(new RegExp(`^(#{1,${maxLevel}})\\s$`), nodeType, (match) => ({ level: match[1].length }));
}

/**
 * Convert `---`, `***` and `___` filling a paragraph to a horizontal rule in place of it, moving
 * the cursor to the next block, or to a new paragraph if the rule is the last block
 */
export function horizontalRuleRule(nodeType: NodeType) {
    return new InputRule(/^(?:---|\*\*\*|___)$/, (state, _match, start, end) => {
        const $start = state.doc.resolve(start);
        const index = $start.index(-1);
        const { paragraph } = state.schema.nodes;

        if ($start.parent.type !== paragraph || end !== $start.end() || !$start.node(-1).canReplaceWith(index, index + 1, nodeType)) {
            return null;
        }

        const tr = state.tr.replaceWith($start.before(), $start.after(), nodeType.create());
        const after = $start.before() + 1;

        if (!tr.doc.resolve(after).nodeAfter) {
            tr.insert(after, paragraph.create());
        }

        return tr.setSelection(Selection.near(tr.doc.resolve(after), 1));
    });
}

/**
 * Apply a mark to the text between two delimiters, removing them, when the closing one is typed
 *
 * @param regexp Expression matching an empty group, the opening delimiter and the text, followed by
 *               the closing delimiter, with the character allowed before the opening delimiter in
 *               a lookbehind, which keeps it out of the match: it may be in code, like the end of
 *               a tag of raw HTML
 */
export function markRule(regexp: RegExp, markType: MarkType) {
    return new InputRule(
        regexp,
        (state, match, start, end) => {
            const [, before, delimiter, text] = match;
            const from = start + before.length;
            const textStart = from + delimiter.length;
            const textEnd = textStart + text.length;

            return state.tr
                .delete(textEnd, end)
                .delete(from, textStart)
                .addMark(from, from + text.length, markType.create())
                .removeStoredMark(markType);
        },
        { inCodeMark: false },
    );
}

/**
 * Convert the Markdown of a link, like `[foo](https://example.test "Title")`, or of an image, like
 * `![foo](image.jpg)`, when its closing parenthesis is typed, as the parser reads it
 */
export const markdownLinkRule = new InputRule(
    /!?\[[^[\]]*\]\([^()]*\)$/,
    (state, match, start, end) => {
        const content = markdownParser.parse(match[0]).firstChild?.content;
        const { link } = state.schema.marks;
        const { image } = state.schema.nodes;
        let isLink = !!content && content.childCount > 0;

        // The whole Markdown is read as a link or an image
        content?.forEach((node) => {
            isLink &&= node.type === image || link?.isInSet(node.marks) !== undefined;
        });

        if (!content || !isLink) {
            return null;
        }

        return state.tr.replaceWith(start, end, content).removeStoredMark(link);
    },
    { inCodeMark: false },
);

/**
 * Build the input rules of the editor
 */
export function buildInputRules(schema: Schema) {
    const rules = smartQuotes.map(outsideMarkup).concat(ellipsis, emDash);
    const { nodes, marks } = schema;

    if (nodes.blockquote) {
        rules.push(blockQuoteRule(nodes.blockquote));
    }
    if (nodes.ordered_list) {
        rules.push(orderedListRule(nodes.ordered_list));
    }
    if (nodes.bullet_list) {
        rules.push(bulletListRule(nodes.bullet_list));
    }
    if (nodes.code_block) {
        rules.push(codeBlockRule(nodes.code_block));
    }
    if (nodes.heading) {
        rules.push(headingRule(nodes.heading, 6));
    }
    if (nodes.horizontal_rule) {
        rules.push(horizontalRuleRule(nodes.horizontal_rule));
    }
    // Underscores inside words, as in `snake_case`, do not mark the text
    if (marks.strong) {
        rules.push(markRule(/(?<=^|[^*])()(\*\*)([^*\s](?:[^*]*[^*\s])?)\*\*$/, marks.strong));
        rules.push(markRule(/(?<=^|[^\p{L}\p{N}_])()(__)([^_\s](?:[^_]*[^_\s])?)__$/u, marks.strong));
    }
    if (marks.em) {
        rules.push(markRule(/(?<=^|[^*])()(\*)([^*\s](?:[^*]*[^*\s])?)\*$/, marks.em));
        rules.push(markRule(/(?<=^|[^\p{L}\p{N}_])()(_)([^_\s](?:[^_]*[^_\s])?)_$/u, marks.em));
    }
    if (marks.html) {
        rules.push(htmlTagRule(marks.html));
    }
    if (marks.code) {
        rules.push(markRule(/(?<=^|[^`])()(`)([^`]+)`$/, marks.code));
    }
    if (marks.link) {
        rules.push(markdownLinkRule);
    }

    return inputRulesPlugin(rules);
}
