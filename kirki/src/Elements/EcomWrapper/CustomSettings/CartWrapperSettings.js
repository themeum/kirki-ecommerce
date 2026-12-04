import React from 'react';
import {
	CART_CONTENT_OPTIONS,
	CART_PAGINATION_DEFAULT,
	CART_PAGINATION_LIMIT,
	CART_PAGINATION_OPTIONS,
	getCartPaginationLabel,
} from './utils';
import { EcommerceIcon } from '../../../EcommerceIcons/EcommerceIcon';

const { kirki } = window;
const { useState, useRef } = kirki.hooks;
const { ChevronDownIcon8, PaginationIcon, AddNormal, RemoveIcon, CloseIcon } = kirki.icons;
const { Wrapper, Label, Select, Button, Popover, PopoverOptionItem, InputNumber, Flex } = kirki.molecules;
const { __ } = window.wp.i18n;

const CartWrapperSettings = () => {
	const elementId = kirki.getSelectedElementId();
	const element = kirki.getCanvasElement(elementId);
	const settings = element?.properties?.settings || {};
	const { content = 'carts', limit, pagination = '' } = settings;
	const selectedContent = CART_CONTENT_OPTIONS.find((option) => option.value === content) || CART_CONTENT_OPTIONS[0];

	const [popover, setPopover] = useState(false);
	const [showPaginationPopover, setShowPaginationPopover] = useState(false);
	const anchorEl = useRef(null);
	const paginationAnchorRef = useRef(null);
	const hasPagination = pagination !== '';

	const update = (changes) => kirki.updateElementProperties(elementId, { settings: { ...settings, ...changes } });
	const closePopover = () => setPopover(false);
	const closePaginationPopover = () => setShowPaginationPopover(false);

	const addPagination = () => {
		if (!hasPagination) {
			// A limit is what pages the cart lines, so pagination starts with one.
			update({ pagination: CART_PAGINATION_DEFAULT, limit: limit || CART_PAGINATION_LIMIT });
		}
		setShowPaginationPopover(true);
	};

	const deletePagination = () => {
		update({ pagination: '' });
		closePaginationPopover();
	};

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
				<Label name={__('Limit', 'kirki-ecommerce')} />
				<InputNumber value={limit} step={1} hasUnit={false} onChange={(value) => update({ limit: value })} />
			</Wrapper>

			<Wrapper type="l-s" ref={paginationAnchorRef}>
				<Label name={__('Pagination', 'kirki-ecommerce')} />
				{!hasPagination ? (
					<Button
						secondary
						styleItemBtn
						fullWidth
						text={__('Add pagination', 'kirki-ecommerce')}
						leftIcon={<PaginationIcon />}
						rightIcon={<AddNormal />}
						onClick={addPagination}
					/>
				) : (
					<Flex align="center" gap={4}>
						<Button
							secondary
							styleItemBtn
							fullWidth
							text={getCartPaginationLabel(pagination)}
							leftIcon={<PaginationIcon />}
							onClick={() => setShowPaginationPopover(true)}
							style={{ flex: 1 }}
						/>
						<Button icon={<RemoveIcon />} onClick={deletePagination} />
					</Flex>
				)}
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
							isActive={content === option.value}
							onClick={() => {
								update({ content: option.value });
								closePopover();
							}}
						/>
					);
				})}
			</Popover>

			<Popover
				open={showPaginationPopover}
				onClose={closePaginationPopover}
				anchorEl={paginationAnchorRef.current}
				hidebackdrop={false}
				anchorOrigin={{ vertical: 'top', horizontal: 'left' }}
				transformOrigin={{ vertical: 'top', horizontal: 'right' }}
				margin={{ right: 24 }}
				size="default"
				header={
					<>
						<Label name={__('Pagination', 'kirki-ecommerce')} size="large" />
						<Button icon={<CloseIcon />} onClick={closePaginationPopover} />
					</>
				}
			>
				<div style={{ padding: '0 16px 16px' }}>
					<Wrapper type="l-s">
						<Label name={__('Type', 'kirki-ecommerce')} />
						<Select
							secondary
							value={pagination}
							options={CART_PAGINATION_OPTIONS}
							onChange={(e, value) => {
								update({ pagination: value });
							}}
						/>
					</Wrapper>
				</div>
			</Popover>
		</Wrapper>
	);
};

export default CartWrapperSettings;
