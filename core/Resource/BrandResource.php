<?php
/** Product brands from the kirki-ecommerce plugin. */
namespace Kirki\EcommerceElements\Resource;

use Kirki\Ecommerce\App\Models\Brand as BrandModel;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Active brands, by name.
 *
 * @phpstan-type Brand array{
 *     id: int,                        // e.g. 1
 *     title: string,                  // e.g. 'Acme'
 *     slug: string,                   // e.g. 'acme'
 *     description: string,            // plain text
 *     logo: string,                   // logo URL; '' when none
 *     count: int,                     // the brand's products
 * }
 */
class BrandResource {
	/**
	 * True when the ecommerce plugin and its Brand model are loaded.
	 *
	 * @return bool
	 */
	public static function is_available(): bool {
		return defined( 'KIRKI_ECOMMERCE_VERSION' ) && class_exists( BrandModel::class );
	}

	/**
	 * One page of brands.
	 *
	 * @param string $search Part of the name; '' for all.
	 * @param int    $page   1-based page number.
	 * @param int    $limit  Brands per page.
	 * @return array{0: list<Brand>, 1: int} The page's brands and the total of all pages.
	 */
	public static function paginate( string $search, int $page, int $limit ): array {
		$brands = BrandModel::with_count( 'products' )->where( 'is_active', 1 );

		if ( '' !== $search ) {
			$brands->where( 'name', 'like', '%' . $search . '%' );
		}

		$result = $brands->order_by( 'name' )->paginate( $limit, $page )->to_array();

		return array( array_map( array( self::class, 'to_array' ), $result['results'] ), $result['total'] );
	}

	/**
	 * Every active brand, for the brand filter.
	 *
	 * @return list<Brand> [] without the plugin.
	 */
	public static function all(): array {
		if ( ! class_exists( BrandModel::class ) ) {
			return array();
		}

		$rows = BrandModel::with_count( 'products' )->where( 'is_active', 1 )->order_by( 'name' )->get()->to_array();

		return array_map( array( self::class, 'to_array' ), $rows );
	}

	/**
	 * @param int $id
	 * @return Brand|null null when it does not exist.
	 */
	public static function find( int $id ): ?array {
		$brand = BrandModel::with_count( 'products' )->find( $id );

		return $brand ? self::to_array( $brand->to_array() ) : null;
	}

	/**
	 * @param array|\ArrayAccess $brand A row, or a model from paginate().
	 * @return Brand
	 */
	private static function to_array( $brand ): array {
		return array(
			'id'          => (int) $brand['id'],
			'title'       => wp_strip_all_tags( (string) $brand['name'] ),
			'slug'        => (string) $brand['slug'],
			'description' => wp_strip_all_tags( (string) $brand['description'] ),
			'logo'        => (string) $brand['logo'],
			'count'       => (int) $brand['products_count'],
		);
	}
}
