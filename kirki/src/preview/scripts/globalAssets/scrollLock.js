let saved = null;

// The asset without an overlay whose hover locks the page, and its pointer listeners.
let hovered = null;

const lockPage = (container) => {
	if (saved) {
		return;
	}

	const { documentElement, body } = document;
	saved = { gutter: documentElement.style.scrollbarGutter, body: body.style.overflow, container };
	body.style.overflow = 'hidden';
	const hasScrollbar = window.innerWidth > documentElement.clientWidth;
	if (hasScrollbar) {
		documentElement.style.scrollbarGutter = 'stable';
	}
	window.kirkiSmoothScrollInstance?.stop();
};

const unlockPage = () => {
	if (!saved) {
		return;
	}

	document.documentElement.style.scrollbarGutter = saved.gutter;
	document.body.style.overflow = saved.body;
	saved = null;
	window.kirkiSmoothScrollInstance?.start();
};

const stopWatchingHover = () => {
	if (!hovered) {
		return;
	}

	hovered.container.removeEventListener('pointerenter', hovered.enter);
	hovered.container.removeEventListener('pointerleave', unlockPage);
	hovered = null;
};

/** Gives the page back its scrolling. */
export const releasePageScroll = () => {
	stopWatchingHover();
	unlockPage();
};

export const holdPageScroll = (container) => {
	stopWatchingHover();

	if (container.dataset.overlay !== undefined) {
		lockPage(container);
		return;
	}

	unlockPage();

	// Touch does not lock background:
	// pointerleave does not fire reliably after a tap, so the page could stay locked.
	const enter = (event) => {
		if (event.pointerType !== 'touch') {
			lockPage(container);
		}
	};
	container.addEventListener('pointerenter', enter);
	container.addEventListener('pointerleave', unlockPage);
	hovered = { container, enter };

	// The cursor can already be over the asset, e.g. when it opened under the cursor (mouse only).
	const canHover = window.matchMedia('(hover: hover)').matches;
	if (canHover && container.matches(':hover')) {
		lockPage(container);
	}
};
