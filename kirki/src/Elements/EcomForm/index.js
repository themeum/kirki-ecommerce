import React from 'react';
import { FORMS } from './forms';
import { EcomComponentIcon } from '../../EcommerceIcons/EcomComponentIcon';

const { kirki } = window;
const { Label, Wrapper, Select } = kirki.molecules;
const { useState } = kirki.hooks;
const { __ } = window.wp.i18n;

/**
 * A form that the frontend sends to this plugin's REST API (core/Renderers/Form/). Its inputs, errors,
 * buttons are kirki-ecom-* children; its states are an instance of the form library asset (a `states`
 * root, edited in Library Edit). The form only picks its type; the server knows the fields.
 */
const EcomForm = ({ elementId, className, elementRef, renderChildren }) => {
	const element = kirki.getCanvasElement(elementId);

	return (
		<form
			{...kirki.getAllAttributes(element)}
			className={className}
			ref={elementRef}
			noValidate
			onSubmit={(event) => event.preventDefault()}
		>
			{renderChildren?.()}
		</form>
	);
};

/** Form type. */
const CustomSettings = () => {
	const elementId = kirki.getSelectedElementId();
	const properties = kirki.getCanvasElement(elementId)?.properties || {};
	// The store update does not re-render the right panel by itself.
	const [type, setType] = useState(properties.type || 'review');

	return (
		<Wrapper>
			<Wrapper type="l-s">
				<Label name={__('Form', 'kirki-ecommerce')} />
				<Select
					value={type}
					options={Object.keys(FORMS).map((value) => ({ value, title: FORMS[value].title }))}
					onChange={(_event, value) => {
						kirki.updateElementProperties(elementId, { type: value });
						setType(value);
					}}
				/>
			</Wrapper>
		</Wrapper>
	);
};

export default {
	name: 'kirki-ecom-form',
	title: 'Ecommerce form',
	getTitle: (element) => `${FORMS[element?.properties?.type]?.title || 'Ecommerce'} form`,
	getIcon: () => <EcomComponentIcon />,
	description: 'A form sent to Kirki eCommerce',
	category: 'ecommerce',
	visibility: false,
	source: 'KirkiEcommerce',
	children: [],
	properties: { tag: 'form', type: 'review' },
	rightPanel: {
		position: true,
		layout: true,
		sizing: true,
		typography: true,
		style: true,
		transforms: true,
		transitions: true,
	},
	controls: { margin: true, padding: true, height: true, width: true },
	Component: EcomForm,
	CustomSettings,
};
