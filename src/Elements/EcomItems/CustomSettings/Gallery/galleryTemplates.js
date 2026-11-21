const THUMBNAIL_IMAGE = 'https://d31d7414w5c76z.cloudfront.net/images/image.webp';

const imageGridTemplate = (columns) => [
	[
		'kirki-ecom-items',
		{
			title: 'Product images',
			source: 'KirkiEcommerce',
			properties: { tag: 'div', type: 'product-images', lockStyleInheritance: true },
			styleVariant: { md: `display:grid;grid-template-columns:${columns};gap:16px;width:100%;height:auto;` },
		},
		[
			[
				'kirki-ecom-item',
				{
					title: 'Product image',
					source: 'KirkiEcommerce',
					properties: { tag: 'div', type: 'product-image' },
					styleVariant: {
						md: 'width:100%;aspect-ratio:1/1;height:auto;border-radius:8px;background-color:#e5e3df;box-sizing:border-box;overflow:hidden;',
					},
				},
				[
					[
						'image',
						{
							title: 'Image',
							properties: {
								tag: 'img',
								noEndTag: true,
								type: 'href',
								load: 'lazy',
								hiDPIStatus: false,
								width: { value: 'auto', unit: '' },
								height: { value: 'auto', unit: '' },
								attributes: { src: THUMBNAIL_IMAGE, alt: 'Product gallery image', href: '', target: '' },
							},
							styleVariant: { md: 'display:block;width:100%;height:100%;object-fit:cover;' },
						},
					],
				],
			],
		],
	],
];

// sliderTemplate styles must always be in sync with the default asset styles in json file for each child.
// With the help of this template, gallery layout will regenerate if switched between types (slider/stack/grid)

const sliderTemplate = [
	[
		'div',
		{
			title: 'Gallery layout',
			properties: { tag: 'div' },

			styleVariant: {
				md: 'display:flex;align-items:stretch;gap:16px;row-gap:16px;column-gap:16px;width:100%;height:auto;flex-direction:row;',
				mobile: 'flex-direction:column-reverse;gap:12px;',
			},
		},
		[
			[
				'kirki-ecom-items',
				{
					title: 'Product images',
					source: 'KirkiEcommerce',
					properties: { tag: 'div', type: 'product-images', lockStyleInheritance: true },
					// contain:size keeps the thumbnails from growing the row, so the strip stays as
					// tall as the main image and scrolls instead. On mobile it is a full width row
					// that scrolls sideways, and contain:none lets the thumbnails give it a height.
					styleVariant: {
						md: 'display:flex;flex-direction:column;gap:12px;row-gap:12px;column-gap:12px;width:132px;flex-shrink:0;min-width:0.0001px;height:auto;contain:size;overflow-x:hidden;overflow-y:auto;scrollbar-width:thin;padding:2px;',
						mobile:
							'flex-direction:row;gap:8px;row-gap:8px;column-gap:8px;width:100%;contain:none;overflow-x:auto;overflow-y:hidden;padding:2px;',
					},
				},
				[
					[
						'kirki-ecom-item',
						{
							title: 'Product image',
							source: 'KirkiEcommerce',
							properties: { tag: 'div', type: 'product-image' },
							// A fixed share of the row on mobile, so the squares keep their size and the
							// strip scrolls instead of squashing them.
							styleVariant: {
								md: 'width:100%;aspect-ratio:1/1;height:auto;flex:0 0 auto;overflow:hidden;flex-grow:0;flex-shrink:0;flex-basis:auto;border-radius:8px;background-color:#e5e3df;box-sizing:border-box;border:2px solid transparent;cursor:pointer;',
								md_hover: 'border-color:#b9b9b9;',
								mobile: 'flex:0 0 auto;width:124px;min-width:0;',
							},
						},
						[
							[
								'image',
								{
									title: 'Image',
									properties: {
										tag: 'img',
										noEndTag: true,
										type: 'href',
										load: 'lazy',
										hiDPIStatus: false,
										width: { value: 'auto', unit: '' },
										height: { value: 'auto', unit: '' },
										attributes: {
											src: THUMBNAIL_IMAGE,
											alt: 'Product gallery thumbnail 1',
											href: '',
											target: '',
										},
									},
									styleVariant: { md: 'display:block;width:100%;height:100%;object-fit:cover;' },
								},
							],
						],
					],
				],
			],

			[
				'kirki-ecom-meta',
				{
					title: 'Main image',
					source: 'KirkiEcommerce',
					properties: { tag: 'div', type: 'gallery-main-product-image' },
					styleVariant: {
						md: 'position:relative;flex:1;min-width:0.0001px;width:100%;aspect-ratio:1/1;height:auto;overflow:hidden;border-radius:8px;background-color:#eee;flex-shrink:0;',
					},
				},
				[
					[
						'image',
						{
							title: 'Image',
							properties: {
								tag: 'img',
								noEndTag: true,
								type: 'href',
								load: 'lazy',
								hiDPIStatus: false,
								width: { value: 'auto', unit: '' },
								height: { value: 'auto', unit: '' },
								attributes: { src: THUMBNAIL_IMAGE, alt: 'Main product image', href: '', target: '' },
							},
							styleVariant: { md: 'display:block;width:100%;height:100%;object-fit:cover;' },
						},
					],

					[
						'kirki-ecom-action',
						{
							title: 'Previous image',
							source: 'KirkiEcommerce',
							properties: {
								tag: 'button',
								type: 'previous-image',
								attributes: { type: 'button', 'aria-label': 'Show previous product image' },
							},
							styleVariant: {
								md: 'position:absolute;top:50%;left:16px;transform:translateY(-50%);display:flex;align-items:center;justify-content:center;width:38px;height:38px;padding:0;border:0;border-radius:50%;background-color:rgba(0, 0, 0, 0.2);color:#fff;cursor:pointer;',
							},
						},
						[
							[
								'svg',
								{
									title: 'Vector',
									properties: {
										tag: 'svg',
										svgOuterHtml:
											'<svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 22 22" fill="none"><path d="M18 11H4m0 0 6-6m-6 6 6 6" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>',
										name: 'Previous arrow',
										attributes: {},
									},
									styleVariant: { md: 'display:block;width:22px;height:22px;' },
								},
							],
						],
					],

					[
						'kirki-ecom-action',
						{
							title: 'Next image',
							source: 'KirkiEcommerce',
							properties: {
								tag: 'button',
								type: 'next-image',
								attributes: { type: 'button', 'aria-label': 'Show next product image' },
							},
							styleVariant: {
								md: 'position:absolute;top:50%;right:16px;transform:translateY(-50%);display:flex;align-items:center;justify-content:center;width:38px;height:38px;padding:0;border:0;border-radius:50%;background-color:rgba(0, 0, 0, 0.2);color:#fff;cursor:pointer;',
							},
						},
						[
							[
								'svg',
								{
									title: 'Vector',
									properties: {
										tag: 'svg',
										svgOuterHtml:
											'<svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 22 22" fill="none"><path d="M4 11h14m0 0-6-6m6 6-6 6" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>',
										name: 'Next arrow',
										attributes: {},
									},
									styleVariant: { md: 'display:block;width:22px;height:22px;' },
								},
							],
						],
					],

					[
						'kirki-ecom-meta',
						{
							title: 'Indicator',
							source: 'KirkiEcommerce',
							properties: { tag: 'div', type: 'gallery-indicator' },
							styleVariant: {
								md: 'position:absolute;left:50%;bottom:16px;transform:translateX(-50%);display:flex;align-items:center;justify-content:center;gap:3px;width:max-content;height:18px;padding:4px 8px;box-sizing:border-box;border-radius:99px;background-color:rgba(0, 0, 0, 0.12);color:#fff;',
							},
						},
						[
							[
								'svg',
								{
									title: 'Vector',
									properties: {
										tag: 'svg',
										svgOuterHtml:
											'<svg xmlns="http://www.w3.org/2000/svg" width="6" height="6" viewBox="0 0 6 6" fill="currentColor"><circle cx="3" cy="3" r="3"/></svg>',
										name: 'Indicator',
										attributes: {},
									},
									styleVariant: { md: 'display:block;height:6px;width:auto;' },
								},
							],
						],
					],
				],
			],
		],
	],
];

/** Keyed by the gallery's `type` setting, so TYPE_OPTIONS maps straight onto a template. */
export const GALLERY_TEMPLATES = {
	slider: sliderTemplate,
	stacked: imageGridTemplate('1fr'),
	grid: imageGridTemplate('repeat(2, 1fr)'),
};
