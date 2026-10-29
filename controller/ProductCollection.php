<?php
/** Kirki Ecommerce product collection integration. */
namespace Kirki\EcommerceElements;

use Kirki\Ecommerce\App\DTO\Product\ProductListFilterDTO;
use Kirki\Ecommerce\App\Resources\Product\ProductListResource;
use Kirki\Ecommerce\App\Services\ProductService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ProductCollection {
	const COLLECTION_TYPE = 'kirki_ecommerce_products';
	const ITEM_TYPE = 'kirki_ecommerce_product';

	public function __construct() {
		add_filter( 'kirki_external_collection_options', array( $this, 'collection_options' ), 10, 2 );
		add_filter( 'kirki_collection_' . self::COLLECTION_TYPE, array( $this, 'products' ), 10, 2 );
		add_filter( 'kirki_dynamic_content_fields', array( $this, 'fields' ), 10, 2 );
		add_filter( 'kirki_dynamic_content', array( $this, 'dynamic_content' ), 10, 2 );
		add_filter( 'kirki_external_collection_item_type', array( $this, 'item_type' ), 10, 2 );
		add_filter( 'kirki_plain_text_dynamic_content_types', array( $this, 'plain_text_types' ) );
	}

	public function plain_text_types( $types ) {
		$types[] = self::ITEM_TYPE;
		return $types;
	}

	private function available() {
		return defined( 'KIRKI_ECOMMERCE_VERSION' ) && class_exists( ProductService::class ) && class_exists( ProductListFilterDTO::class );
	}

	public function collection_options( $options, $args ) {
		if ( $this->available() ) {
			$options[] = array(
				'title'   => __( 'Ecommerce', 'kirki' ),
				'options' => array( array(
					'title'          => __( 'Products', 'kirki' ),
					'value'          => 'products',
					'collectionType' => self::COLLECTION_TYPE,
				) ),
			);
		}
		return $options;
	}

	public function item_type( $item_type, $type ) {
		return 'products' === $type ? self::ITEM_TYPE : $item_type;
	}

	public function products( $value, $args ) {
		$per_page = max( 1, (int) ( $args['item_per_page'] ?? 3 ) );
		$page     = max( 1, (int) ( $args['current_page'] ?? 1 ) );
		$offset   = max( 0, (int) ( $args['offset'] ?? 0 ) );
		$empty    = array( 'data' => array(), 'pagination' => array( 'total_count' => 0, 'total_pages' => 0, 'per_page' => $per_page, 'current_page' => $page ), 'itemType' => self::ITEM_TYPE );
		if ( ! $this->available() ) {
			return $empty;
		}

		$sorting = $args['sorting'] ?? array();
		if ( is_string( $sorting ) ) {
			$sorting = json_decode( $sorting, true );
		}
		$sorting = is_array( $sorting ) ? $sorting : array();
		$sort_by = $sorting['orderby'] ?? 'id';
		$sort_by = 'date' === $sort_by ? 'created_at' : $sort_by;
		// only allow certain fields to be used for sorting, default to 'id' if an invalid field is provided.
		if ( ! in_array( $sort_by, array( 'id', 'title', 'created_at', 'updated_at' ), true ) ) {
			$sort_by = 'id';
		}
		$start       = $offset + ( $page - 1 ) * $per_page;
		$source_page = intdiv( $start, $per_page ) + 1;
		$skip        = $start % $per_page;
		$filters     = ProductListFilterDTO::from_array( array(
			'status'     => 'published',
			'limit'      => $per_page,
			'page'       => $source_page,
			'search'     => $args['q'] ?? '',
			'sort_by'    => $sort_by,
			'sort_order' => strtoupper( $sorting['order'] ?? 'DESC' ) === 'ASC' ? 'asc' : 'desc',
		) );

		try {
			$service   = new ProductService();
			$paginator = $service->paginated( $filters );
			$meta      = $paginator->to_array();
			$items     = $paginator->items()->all();
			if ( $skip && $source_page * $per_page < $meta['total'] ) {
				$filters->page = $source_page + 1;
				$items = array_merge( $items, $service->paginated( $filters )->items()->all() );
			}
			$items = array_slice( $items, $skip, $per_page );
			$total = max( 0, (int) $meta['total'] - $offset );
			return array(
				'data'       => array_map( array( $this, 'product_data' ), $items ),
				'pagination' => array( 'total_count' => (int) $meta['total'], 'total_pages' => (int) ceil( $total / $per_page ), 'per_page' => $per_page, 'current_page' => $page ),
				'itemType'   => self::ITEM_TYPE,
			);
		} catch ( \Throwable $exception ) {
			return $empty;
		}
	}

	private function product_data( $product ) {
		$media = $product->media ? $product->media->first() : null;
		$image = $media && ! empty( $media->ID ) ? wp_get_attachment_image_url( $media->ID, 'large' ) : '';
		// Some valid media attachments do not have a generated `large` size.
		// Use the original attachment URL in that case so the editor still gets
		// a usable source URL.
		if ( ! $image && $media && ! empty( $media->ID ) ) {
			$image = wp_get_attachment_url( $media->ID );
		}
		$data = array(
			'id'         => (int) $product->id,
			'product_id' => (string) $product->id,
			'title'      => (string) $product->title,
			'slug'       => (string) $product->slug,
			'image'      => $image ? $image : '',
			'status'     => (string) $product->status,
		);

		// The ecommerce list resource supplies aggregated stock and formatted prices.
		// It expects a variant, so preserve the basic product data if none exists.
		if ( class_exists( ProductListResource::class ) && $product->variants && $product->variants->first() ) {
			try {
				$resource = ProductListResource::make( $product );
				foreach ( array( 'sku', 'inventory', 'availability_status', 'availability_label', 'created_at', 'updated_at' ) as $field ) {
					$value = $resource[ $field ] ?? '';
					if ( $value instanceof \DateTimeInterface ) {
						$value = $value->format( DATE_ATOM );
					}
					$data[ $field ] = is_scalar( $value ) ? wp_strip_all_tags( (string) $value ) : '';
				}
				foreach ( array( 'base_price', 'display_price', 'base_sale_price', 'display_sale_price' ) as $field ) {
					$money = $resource[ $field . '_money_object' ] ?? null;
					$data[ $field ] = is_object( $money ) ? (string) ( $money->display ?? '' ) : (string) ( $money['display'] ?? '' );
				}
			} catch ( \Throwable $exception ) {
				// A resource failure should not hide the rest of the collection.
			}
		}
		return $data;
	}

	public function fields( $data, $collection ) {
		if ( ( $collection['collectionType'] ?? '' ) !== self::COLLECTION_TYPE || ! $this->available() ) {
			return $data;
		}
		$content_type = $collection['elementContentType'] ?? '';
		if ( 'content' === $content_type || 'image' === $content_type ) {
			$data['typeValuesAttr'][ $content_type ][ self::ITEM_TYPE ] = 'image' === $content_type ? array(
				array( 'title' => __( 'Image', 'kirki' ), 'value' => 'image' ),
			) : array(
				array( 'title' => __( 'ID', 'kirki' ), 'value' => 'product_id' ),
				array( 'title' => __( 'Title', 'kirki' ), 'value' => 'title' ),
				array( 'title' => __( 'Slug', 'kirki' ), 'value' => 'slug' ),
				array( 'title' => __( 'SKU', 'kirki' ), 'value' => 'sku' ),
				array( 'title' => __( 'Price', 'kirki' ), 'value' => 'display_price' ),
				array( 'title' => __( 'Sale price', 'kirki' ), 'value' => 'display_sale_price' ),
				array( 'title' => __( 'Base price', 'kirki' ), 'value' => 'base_price' ),
				array( 'title' => __( 'Base sale price', 'kirki' ), 'value' => 'base_sale_price' ),
				array( 'title' => __( 'Inventory', 'kirki' ), 'value' => 'inventory' ),
				array( 'title' => __( 'Availability', 'kirki' ), 'value' => 'availability_label' ),
				array( 'title' => __( 'Availability status', 'kirki' ), 'value' => 'availability_status' ),
				array( 'title' => __( 'Status', 'kirki' ), 'value' => 'status' ),
				array( 'title' => __( 'Created at', 'kirki' ), 'value' => 'created_at' ),
				array( 'title' => __( 'Updated at', 'kirki' ), 'value' => 'updated_at' ),
			);
			$data['typeValues'][ $content_type ][] = array( 'title' => __( 'Product', 'kirki' ), 'value' => self::ITEM_TYPE );
		}
		return $data;
	}

	public function dynamic_content( $value, $args ) {
		$dynamic = $args['dynamicContent'] ?? array();
		$collection = $args['collectionProperties'] ?? array();
		$options    = $args['options'] ?? array();

		// Existing collection item templates are created with WordPress post
		// defaults. Keep those saved layouts working when they are used inside
		// an Ecommerce product collection, without treating products as posts.
		$is_product_collection =
			( $collection['collectionType'] ?? '' ) === self::COLLECTION_TYPE &&
			( $collection['type'] ?? '' ) === 'products';
		$is_product_item = ( $options['itemType'] ?? '' ) === self::ITEM_TYPE;
		$legacy_fields   = array(
			'post_title'     => 'title',
			'featured_image' => 'image',
		);

		if (
			( $is_product_collection || $is_product_item ) &&
			( $dynamic['type'] ?? '' ) === 'post' &&
			(
				isset( $legacy_fields[ $dynamic['value'] ?? '' ] ) ||
				// Existing Content Manager collection templates store image fields
				// under generated `k-…` keys. In a Products collection those legacy
				// image bindings resolve to the product's primary media.
				str_starts_with( (string) ( $dynamic['value'] ?? '' ), 'k-' )
			)
		) {
			$dynamic['type']  = self::ITEM_TYPE;
			$dynamic['value'] = $legacy_fields[ $dynamic['value'] ] ?? 'image';
		}

		if ( ( $dynamic['type'] ?? '' ) !== self::ITEM_TYPE || ! $this->available() ) {
			return $value;
		}
		$field = $dynamic['value'] ?? '';
		if ( ! in_array( $field, array( 'product_id', 'title', 'slug', 'image', 'sku', 'display_price', 'display_sale_price', 'base_price', 'base_sale_price', 'inventory', 'availability_label', 'availability_status', 'status', 'created_at', 'updated_at' ), true ) ) {
			return $value;
		}
		$item = $options[ self::ITEM_TYPE ] ?? $args['collectionItem'] ?? array();
		$item = is_object( $item ) ? (array) $item : $item;
		if ( ! isset( $item[ $field ] ) && ! empty( $item['id'] ) ) {
			try {
				$product = ( new ProductService() )->find( (int) $item['id'] );
				$item = 'published' === $product->status ? $this->product_data( $product ) : array();
			} catch ( \Throwable $exception ) {
				$item = array();
			}
		}
		if ( 'image' === $field ) {
			return array( 'src' => esc_url_raw( $item['image'] ?? '' ) );
		}
		return $item[ $field ] ?? '';
	}
}
