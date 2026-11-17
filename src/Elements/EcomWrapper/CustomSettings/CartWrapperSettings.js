import React from 'react';
import { CART_CONTENT_OPTIONS, CART_PAGINATION_OPTIONS, CART_STATE_TABS } from './utils';
import { EcommerceIcon } from '../../../EcommerceIcons/EcommerceIcon';

const { kirki } = window;
const { useState, useRef } = kirki.hooks;
const { ChevronDownIcon8 } = kirki.icons;
const { Wrapper, Label, Tabs, Tab, Select, Button, Popover, PopoverOptionItem } = kirki.molecules;
const { __ } = window.wp.i18n;

const CartWrapperSettings = () => {
	const elementId = kirki.getSelectedElementId();
	const element = kirki.getCanvasElement(elementId);
	const settings = element?.properties?.settings || {};
	const { content = 'carts', state = 'added', pagination = 'load-more' } = settings;
	const selectedContent = CART_CONTENT_OPTIONS.find((option) => option.value === content) || CART_CONTENT_OPTIONS[0];
	const update = (changes) => kirki.updateElementProperties(elementId, { settings: { ...settings, ...changes } });
	const stateIndex = Math.max(
		0,
		CART_STATE_TABS.findIndex((tab) => tab.value === state),
	);

	const [popover, setPopover] = useState(false);
	const anchorEl = useRef(null);
	const closePopover = () => setPopover(false);

	return (
		<Wrapper>
			<Button
				cmsConnected
				fullWidth
				ref={anchorEl}
				leftIcon={<EcommerceIcon />}
				rightIcon={<ChevronDownIcon8 />}
				text={selectedContent.title}
				active={Boolean(anchorEl)}
				onClick={() => setPopover((prev) => !prev)}
			/>

			<Wrapper type="l-s">
				<Label name={__('State', 'kirki')} />
				<Tabs
					value={stateIndex}
					onChange={(_ev, index) => update({ state: CART_STATE_TABS[index].value })}
					scrollable={false}
					isSecondary
				>
					{CART_STATE_TABS.map((tab) => (
						<Tab key={tab.value} label={tab.label} />
					))}
				</Tabs>
			</Wrapper>

			<Wrapper type="l-s">
				<Label name={__('Pagination', 'kirki')} />
				<Select
					secondary
					value={pagination}
					options={CART_PAGINATION_OPTIONS}
					onChange={(e, value) => {
						update({ pagination: value });
					}}
				/>
			</Wrapper>

			<Popover
				open={popover}
				onClose={closePopover}
				anchorEl={anchorEl.current}
				anchorOrigin={{ vertical: 'center', horizontal: 'center' }}
				transformOrigin={{ vertical: 'center', horizontal: 'center' }}
				size="md"
			>
				{CART_CONTENT_OPTIONS.map((option) => {
					return (
						<PopoverOptionItem
							key={option.value}
							title={option.title}
							disableCheckIcon
							leftIcon={option.icon}
							isActive={settings?.content === option.value}
							onClick={() => {
								update({ content: option.value });
								closePopover();
							}}
						/>
					);
				})}
			</Popover>
		</Wrapper>
	);
};

export default CartWrapperSettings;
