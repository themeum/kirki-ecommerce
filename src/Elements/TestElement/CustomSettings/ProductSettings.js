import React from 'react';
import { InstanceIcon } from '../Icons/InstanceIcon';

const { kirki } = window;
const { Button, Label, Wrapper, DynamicContentSearchPopup } = kirki.molecules;
const { ChevronDownIcon8, ContentManagerIcon } = kirki.icons;
const { __ } = window.wp.i18n;
const { useRef, useState } = kirki.hooks;

const ProductSettings = () => {
	const elementId = kirki.getSelectedElementId();
	const element = kirki.getCanvasElement(elementId);
	const settings = element?.properties?.settings || {};
	const update = (changes) => kirki.updateElementProperties(elementId, { settings: { ...settings, ...changes } });
	const anchorEl = useRef(null);
	const [showSearchDynamicOption, setShowSearchDynamicOption] = useState(false);

	return (
		<Wrapper>
			<Wrapper type="l-s">
				<Label name={window.wp.i18n.__('State', 'kirki')} />
				<Button
					ref={anchorEl}
					cmsConnected
					fullWidth
					leftIcon={<InstanceIcon />}
					rightIcon={<ChevronDownIcon8 />}
					text="Product"
					onClick={() => setShowSearchDynamicOption((prev) => !prev)}
				/>
			</Wrapper>
			{/* {showSearchDynamicOption && (
				<DynamicContentSearchPopup
					option={[]}
					anchorEl={anchorEl}
					open={showSearchDynamicOption}
					closeHandler={() => setShowSearchDynamicOption((prev) => !prev)}
					anchorOrigin={{ vertical: 'bottom', horizontal: 'center' }}
					transformOrigin={{ vertical: 'top', horizontal: 'center' }}
				/>
			)} */}
		</Wrapper>
	);
};

export default ProductSettings;
