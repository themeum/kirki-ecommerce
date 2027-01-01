# Creating ecommerce preset templates

Use these instructions when building dummy, editable Builder templates from a design screenshot.

## Required inputs

- The design screenshot and component name.
- The asset ID, such as `cart-success-toast`.
- Every target JSON path. If there are multiple variants, identify which part of the screenshot belongs to each file.
- The state names and their design mapping when the screenshot or target file does not make them clear.

## Build the template

1. Read each target file and the closest existing template in this directory. Follow its exported `blocks`, `styles`, `root`, and `customFonts` structure. If a target is empty, create that structure using a neighboring template as a reference.
2. Match the assigned design's layout, spacing, colors, text, and visible controls with ordinary editable Kirki elements. Use Kirki's existing placeholder image URL when a product image is needed. The content can be dummy; the element names, properties, and tree structure must be correct.
3. Treat each variant as a separate JSON file. Variants are alternative designs of the same asset. States are conditions *within* a variant. For example, a detailed success toast in `base.json` and a compact toast in `small.json` can each have one `default` state.
4. Preserve an existing `states` root, its direct state child IDs, the order of its `children` array, and each child's `properties.state`. Build or revise the content inside those states. If the file is empty, create a `states` root and the required state children. Do not merge separate states into one child.

## Root and state properties

The root block uses `name: "states"` and these properties, with the actual asset ID:

```json
{
	"tag": "div",
	"library": "ecommerce",
	"sourceId": "kirki-ecommerce",
	"assetId": "cart-success-toast"
}
```

Each direct state child uses the registered element `name` appropriate for the asset and `source: "KirkiEcommerce"`. Its `properties` include `tag`, the component `type`, and its own `state`. For example, a toast wrapper can use:

```json
{
	"name": "kirki-ecom-wrapper",
	"source": "KirkiEcommerce",
	"properties": {
		"tag": "div",
		"type": "cart-success-toast",
		"state": "default"
	}
}
```

Use `state` for conditions such as `default`, `empty`, or `loading`. Use `type` for the registered ecommerce component or behavior. Follow the existing template when its state children have a different registered element name, such as `kirki-ecom-action`.

Use ordinary Kirki elements for layout and static content. Use `kirki-ecom-action`, `kirki-ecom-item`, `kirki-ecom-meta`, and `kirki-ecom-wrapper` only where their roles apply. Keep their `name`, `source`, and relevant `properties` consistent with existing templates.

## IDs and references

- Generate fresh block and style IDs. IDs must be unique within and across all variants being created. Do not copy IDs from another template, exported screenshot data, or a sibling variant.
- Each block map key must equal that block's `id`. Each style map key must equal that style's `id`.
- Every `parentId`, `children`, and `styleIds` reference must resolve. Do not leave orphaned blocks or styles.
- **Do not add `libraryNodeId` to source JSON.** The provider sync process assigns library node identities.

## Finish

Inspect each file for valid JSON, correct variant and state mapping, element properties, unique IDs, and valid references. Change only the requested template files. Update the preset catalog or source code only when requested.
