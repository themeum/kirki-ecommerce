let saved = null;

// The asset without an overlay whose hover locks the page, and its pointer listeners.
let hovered = null;

const lockPage = (container) => {
	if (saved) {
		return;
	}

	const { documentElement, body } = document;
	saved = { html: documentElement.style.overflow, body: body.style.overflow, container };
	documentElement.style.overflow = 'hidden';
	body.style.overflow = 'hidden';
	window.kirkiSmoothScrollInstance?.stop();
};

const unlockPage = () => {
	if (!saved) {
		return;
	}

	document.documentElement.style.overflow = saved.html;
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

	const enter = () => lockPage(container);
	container.addEventListener('pointerenter', enter);
	container.addEventListener('pointerleave', unlockPage);
	hovered = { container, enter };

	// The cursor can already be over the asset, e.g. when it opened under the cursor.
	if (container.matches(':hover')) {
		lockPage(container);
	}
};
