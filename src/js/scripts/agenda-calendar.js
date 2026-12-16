/**
 * acf/agenda calendar style: opens a moment's window (a native popover, see
 * blocks/agenda/parts/calendar.php) next to the moment that was clicked, with
 * a caret pointing at it, instead of centred on the screen — like a calendar
 * app. Prefers the right side, flips left when there is no room, and keeps
 * the window inside the viewport. Scroll or resize moves it along.
 *
 * Document-level listeners, because the calendar's HTML is replaced through
 * REST on every month change. Without this script the popovers still work,
 * centred.
 */
// Only where a calendar is on the page, and only in browsers with the popover
// API (Safari 17+, Firefox 125+): elsewhere ":popover-open" is not a valid
// selector and would throw on every scroll.
const supported = typeof HTMLElement !== "undefined" && Object.prototype.hasOwnProperty.call(HTMLElement.prototype, "popover");
if (supported && document.querySelector("[data-own-agenda-calendar]")) {
  initCalendarPopovers();
}

function initCalendarPopovers() {
  const SELECTOR = ".own-agenda-cal-popover";
  const GAP = 12;
  const MARGIN = 16;

  let lastInvoker = null;
  const invokers = new WeakMap();

  // Back to the centred fallback. The inline position from an earlier
  // placement has to go too, or it would pin the "centred" window there.
  function unanchor(popover) {
    popover.classList.remove("is-anchored");
    popover.style.removeProperty("left");
    popover.style.removeProperty("top");
    delete popover.dataset.side;
  }

  function place(popover) {
    const invoker = invokers.get(popover);
    if (!invoker || !invoker.isConnected) {
      unanchor(popover);
      return;
    }

    const anchor = invoker.getBoundingClientRect();
    if (anchor.width === 0 && anchor.height === 0) {
      unanchor(popover);
      return;
    }

    popover.classList.add("is-anchored");
    const { width, height } = popover.getBoundingClientRect();
    const vw = document.documentElement.clientWidth;
    const vh = window.innerHeight;

    // Too narrow for a window beside the moment: fall back to centred.
    if (vw < width + 2 * MARGIN + GAP) {
      unanchor(popover);
      return;
    }

    let side = "right";
    let left = anchor.right + GAP;
    if (left + width > vw - MARGIN) {
      side = "left";
      left = anchor.left - GAP - width;
    }
    left = Math.min(Math.max(left, MARGIN), vw - MARGIN - width);

    const anchorMid = anchor.top + anchor.height / 2;
    let top = anchorMid - 32;
    top = Math.min(Math.max(top, MARGIN), Math.max(MARGIN, vh - MARGIN - height));

    // Keep the caret on the straight part of the side, clear of the
    // rounded corner (the theme's radius setting can make it large).
    const inset = Math.max(20, (parseFloat(getComputedStyle(popover).borderTopLeftRadius) || 0) + 10);
    const caret = Math.min(Math.max(anchorMid - top, inset), height - inset);

    popover.dataset.side = side;
    popover.style.left = `${Math.round(left)}px`;
    popover.style.top = `${Math.round(top)}px`;
    popover.style.setProperty("--own-cal-caret-y", `${Math.round(caret)}px`);
  }

  function openPopovers() {
    return document.querySelectorAll(`${SELECTOR}:popover-open`);
  }

  document.addEventListener(
    "click",
    (event) => {
      const invoker = event.target.closest?.("[popovertarget]");
      if (invoker && invoker.getAttribute("popovertargetaction") !== "hide") {
        lastInvoker = invoker;
      }
    },
    true,
  );

  // Hide the window until "toggle" has placed it: that event fires after the
  // popover is already shown, so without this it would paint centred for a
  // frame first.
  document.addEventListener(
    "beforetoggle",
    (event) => {
      if (event.newState === "open" && event.target instanceof HTMLElement && event.target.matches(SELECTOR)) {
        event.target.classList.add("is-placing");
      }
    },
    true,
  );

  document.addEventListener(
    "toggle",
    (event) => {
      const popover = event.target;
      if (!(popover instanceof HTMLElement) || !popover.matches(SELECTOR)) {
        return;
      }

      if (event.newState === "open") {
        const invoker =
          lastInvoker && lastInvoker.getAttribute("popovertarget") === popover.id
            ? lastInvoker
            : document.querySelector(`[popovertarget="${popover.id}"]:not([popovertargetaction="hide"])`);
        invokers.set(popover, invoker);
        invoker?.setAttribute("aria-expanded", "true");
        place(popover);
        popover.classList.remove("is-placing");
      } else {
        invokers.get(popover)?.setAttribute("aria-expanded", "false");
      }
    },
    true,
  );

  let frame = 0;
  function reposition() {
    if (frame) return;
    frame = requestAnimationFrame(() => {
      frame = 0;
      openPopovers().forEach(place);
    });
  }

  window.addEventListener("scroll", reposition, { passive: true, capture: true });
  window.addEventListener("resize", reposition, { passive: true });
}
