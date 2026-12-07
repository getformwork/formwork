import { debounce } from "../../utils/events";
import { $, $$ } from "../../utils/selectors";
import { Tooltip, type TooltipOptions } from "./tooltip";

/**
 * Handles the tooltips of the page
 *
 * They are shown for the elements with `data-tooltip` (the `title` attributes are converted), for
 * truncated texts and for focused buttons. Only one is shown at a time, and only while its element
 * can have it (see `canShow()`): this is checked before showing it, whenever the page changes while
 * it is shown, and the events received late, like the debounced pointer moves, are discarded when
 * the pointer has done something else since then
 */
export class Tooltips {
    /**
     * Tooltip currently shown
     */
    tooltip?: Tooltip;
    /**
     * Element of the tooltip currently shown
     */
    element?: HTMLElement;
    /**
     * Number of mouse button presses and of exits of the pointer from an element, to discard the
     * pointer moves made before them: the pointer may have left the element of the tooltip, even
     * the window, without moving on another element
     */
    changes = 0;
    /**
     * Whether the mouse has been used after the keyboard, as when the focus comes from a click or
     * is given back to a clicked button, e.g. when the window gets the focus again
     */
    pointerUsed = false;
    /**
     * Observer of the changes to the page while a tooltip is shown, which may remove, hide or
     * disable its element, or open a modal or a menu over it
     */
    observer = new MutationObserver(() => {
        if (this.element && this.tooltip && !this.tooltip.removed && !this.canShow(this.element)) {
            this.remove();
        }
    });

    /**
     * Convert the titles and listen to the pointer and focus events
     */
    constructor() {
        $$("[title]", document.body).forEach((element) => {
            element.dataset.tooltip = element.title;
            element.removeAttribute("title");
        });

        const handleMousemove = debounce((event: MouseEvent, changes: number) => this.handleMousemove(event, changes), 500);

        document.addEventListener("mousemove", (event) => handleMousemove(event, this.changes));

        document.addEventListener(
            "mousedown",
            () => {
                this.changes++;
                this.pointerUsed = true;
            },
            { capture: true },
        );

        document.addEventListener(
            "mouseout",
            () => {
                this.changes++;
            },
            { capture: true },
        );

        document.addEventListener(
            "keydown",
            () => {
                this.pointerUsed = false;
            },
            { capture: true },
        );

        document.addEventListener("focusin", (event) => this.handleFocusin(event));

        // The element may move away from its tooltip when the window is resized
        window.addEventListener("resize", () => this.remove());
    }

    /**
     * Show the tooltip of the element under the pointer and the one of its truncated text
     *
     * @param changes Mouse button presses and exits of the pointer when it moved
     */
    private handleMousemove(event: MouseEvent, changes: number) {
        // The event is debounced: a click made meanwhile has removed the tooltip, which would
        // otherwise be shown again with the pointer still, and the pointer may have left the
        // element without moving again, so that no `mouseout` would remove the tooltip
        if (changes !== this.changes) {
            return;
        }

        const target = event.target as HTMLElement;

        // The event is debounced, its target may have been removed in the meantime
        if (!target.isConnected) {
            return;
        }

        const pointer = {
            position: { x: event.pageX, y: event.pageY },
            offset: { x: 0, y: 16 },
        };

        const element = target.closest<HTMLElement>("[data-tooltip]");

        if (element) {
            if (this.isShownFor(element)) {
                return;
            }

            this.track(element);

            if (!this.canShow(element)) {
                return;
            }

            this.display(element, element.dataset.tooltip as string, pointer);
        }

        const truncableElement = target.closest<HTMLElement>(".truncate");

        if (truncableElement && truncableElement.offsetWidth < truncableElement.scrollWidth) {
            if (this.isShownFor(truncableElement)) {
                return;
            }

            this.track(truncableElement);

            if (!this.canShow(truncableElement)) {
                return;
            }

            this.display(truncableElement, (truncableElement.textContent ?? "").trim(), pointer);
        }
    }

    /**
     * Show immediately the tooltip of a button that gets the focus from the keyboard
     */
    private handleFocusin(event: FocusEvent) {
        // A button focused by a click has already shown its tooltip at the pointer, if any:
        // showing it again on its side would make it flicker, and stay after the click
        if (this.pointerUsed) {
            return;
        }

        const target = event.target as HTMLElement;

        const element = target.closest<HTMLElement>("[data-tooltip]");

        if (!element || !(element.tagName.toLowerCase() === "button" || element.classList.contains("button"))) {
            return;
        }

        if (this.isShownFor(element)) {
            return;
        }

        this.track(element);

        if (!this.canShow(element)) {
            return;
        }

        this.display(element, element.dataset.tooltip as string, {
            position: "bottom",
            offset: { x: 0, y: 4 },
        });
    }

    /**
     * Return whether the tooltip shown belongs to an element
     */
    private isShownFor(element: HTMLElement) {
        return this.element === element && !this.tooltip?.removed;
    }

    /**
     * Return whether an element can have its tooltip: it must be in the page and visible, not
     * disabled (it would get no `mouseout`), not covered by a modal, and its menu must not be open,
     * as the tooltip would cover it
     */
    private canShow(element: HTMLElement) {
        const openModal = $(".modal.open");

        return element.isConnected && element.checkVisibility() && !element.matches(":disabled") && element.getAttribute("aria-expanded") !== "true" && (!openModal || openModal.contains(element));
    }

    /**
     * Remove the tooltip shown, if any
     */
    private remove() {
        this.tooltip?.remove();
        this.observer.disconnect();
    }

    /**
     * Make an element the owner of the tooltip, removing the previous one
     */
    private track(element: HTMLElement) {
        this.element = element;
        this.tooltip?.remove();
    }

    /**
     * Show a tooltip for an element
     *
     * @param element Element the tooltip refers to
     * @param text    Text of the tooltip
     * @param options Position and offset of the tooltip
     */
    private display(element: HTMLElement, text: string, options: Pick<TooltipOptions, "position" | "offset">) {
        this.tooltip = new Tooltip(text, { referenceElement: element, delay: 0, ...options });
        // These tooltips only show a text: they must not cover the element under the pointer,
        // preventing it from being clicked
        this.tooltip.element.style.pointerEvents = "none";
        this.tooltip.show();
        this.observer.observe(document.body, {
            subtree: true,
            childList: true,
            attributes: true,
            attributeFilter: ["class", "style", "hidden", "disabled", "aria-expanded"],
        });
    }
}
