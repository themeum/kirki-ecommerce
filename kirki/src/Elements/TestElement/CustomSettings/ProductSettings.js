import React from 'react';

import { EcommerceIcon } from '../../../EcommerceIcons/EcommerceIcon';

const { kirki } = window;
const { Button, Label, Wrapper, Popover, PopoverOptionItem } = kirki.molecules;
const { ChevronDownIcon8 } = kirki.icons;
const { __ } = window.wp.i18n;
const { useRef, useState } = kirki.hooks;

const PRODUCT_OPTIONS = [{ value: 'product', title: 'Product', icon: <EcommerceIcon /> }];

const ProductSettings = () => {
	const [popover, setPopover] = useState(false);
	const elementId = kirki.getSelectedElementId();
	const element = kirki.getCanvasElement(elementId);
	const settings = element?.properties?.settings || {};
	const update = (changes) => kirki.updateElementProperties(elementId, { settings: { ...settings, ...changes } });
	const anchorEl = useRef(null);
	const closePopover = () => setPopover(false);

	return (
		<Wrapper>
			<Wrapper type="l-s">
				<Label name={window.wp.i18n.__('Content', 'kirki-ecommerce')} />
				<Button
					ref={anchorEl}
					cmsConnected
					fullWidth
					leftIcon={<EcommerceIcon />}
					rightIcon={<ChevronDownIcon8 />}
					text="Product"
					onClick={() => setPopover((prev) => !prev)}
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
				{PRODUCT_OPTIONS.map((option) => {
					return (
						<PopoverOptionItem
							key={option.value}
							title={option.title}
							disableCheckIcon
							leftIcon={option.icon}
							isActive={settings?.product === option.value}
							onClick={() => {
								update({ product: option.value });
								closePopover();
							}}
						/>
					);
				})}
			</Popover>
		</Wrapper>
	);
};

export default ProductSettings;
