import { GALLERY_TEMPLATES } from './galleryTemplates';

const { kirki } = window;

export const applyGalleryType = (galleryId, type) => {
	const template = GALLERY_TEMPLATES[type];
	const gallery = kirki.getCanvasElement(galleryId);
	if (!template || !gallery) {
		return;
	}

	(gallery.children || []).forEach((childId) => {
		kirki.deleteElement({ elementId: childId, forceDelete: true, changeElementSelector: false });
	});

	const generated = kirki.generateElementWithTemplate({}, galleryId, template);

	kirki.addElements(generated);

	kirki.updateElement({
		element: {
			...kirki.getCanvasElement(galleryId),
			children: Object.keys(generated).filter((id) => generated[id].parentId === galleryId),
		},
	});
};
