import React from 'react';
import { ACTION_STATES, getActionState } from '../actionStates';

const { kirki } = window;
const { Label, Wrapper, Tabs, Tab } = kirki.molecules;
const { useState } = kirki.hooks;
const { __ } = window.wp.i18n;

/** "State" of a stateful action (actionStates.js): which action-state child the canvas shows. */
const ActionStateSettings = () => {
	const elementId = kirki.getSelectedElementId();
	const element = kirki.getCanvasElement(elementId);
	const states = ACTION_STATES[element?.properties?.type] || [];
	// The store update does not re-render the right panel by itself.
	const [state, setState] = useState(getActionState(element));

	return (
		<Wrapper type="l-s">
			<Label name={__('State', 'kirki-ecommerce')} />
			<Tabs
				value={Math.max(0, states.findIndex((item) => item.value === state))}
				onChange={(_event, index) => {
					const settings = kirki.getCanvasElement(elementId)?.properties?.settings || {};
					kirki.updateElementProperties(elementId, { settings: { ...settings, state: states[index].value } });
					setState(states[index].value);
				}}
				scrollable={false}
				isSecondary
			>
				{states.map((item) => (
					<Tab key={item.value} label={item.label} />
				))}
			</Tabs>
		</Wrapper>
	);
};

export default ActionStateSettings;
