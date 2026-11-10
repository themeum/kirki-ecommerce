import React from 'react';

const { kirki } = window;
const { Wrapper, Label, Select, Tabs, Tab } = kirki.molecules;
const { __ } = window.wp.i18n;

const AFTER_ACTION_OPTIONS = [
	{ value: 'show-notification', title: __('Show notification', 'kirki') },
];
const STATES = [
	{ value: 'none', label: __('Default', 'kirki') },
	{ value: 'success', label: __('Success', 'kirki') },
	{ value: 'fail', label: __('Fail', 'kirki') },
];

const SubmitReviewFormSettings = ({ settings = {}, onChange }) => {
	return (
		<Wrapper>
			<Wrapper type="l-s">
				<Label name={__('After action', 'kirki')} />
				<Select
					name="after-action"
					value={settings.onSubmit?.type || 'show-notification'}
					options={AFTER_ACTION_OPTIONS}
					onChange={(_, value) => onChange({ onSubmit: { ...settings.onSubmit, type: value } })}
					size="sm"
				/>
			</Wrapper>
			<Wrapper type="l-s">
				<Label name={__('State', 'kirki')} />
				<Tabs
					value={Math.max(0, STATES.findIndex((state) => state.value === settings.state))}
					onChange={(_event, index) => onChange({ state: STATES[index].value })}
					scrollable={false}
					isSecondary
				>
					{STATES.map((state) => (
						<Tab key={state.value} label={state.label} />
					))}
				</Tabs>
			</Wrapper>
		</Wrapper>
	);
};

export default SubmitReviewFormSettings;
