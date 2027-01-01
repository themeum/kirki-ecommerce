<?php

namespace Kirki\Ecommerce\Database\Seeders;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Models\Attribute;
use Kirki\Ecommerce\App\Services\SampleDataImporter;
use Kirki\Ecommerce\App\Setup\Presets\PresetRepository;
use Kirki\Ecommerce\Framework\Database\Seeder;
use Kirki\Ecommerce\Framework\Supports\Facades\Log;

use function Kirki\Ecommerce\Framework\app;
use function Kirki\Ecommerce\Framework\throw_if;

/**
 * Seeds every attribute of the preset data, with the values of all industries.
 *
 * @since 1.0.0
 */
class AttributeSeeder extends Seeder
{
    /**
     * Create the common and industry attributes, each slug once and each value once.
     *
     * @since 1.0.0
     *
     * @return void
     * @throws \Exception When the presets cannot be read.
     */
    public function run(): void
    {
        $presets = app()->make(PresetRepository::class);
        $common = $presets->get_common();

        throw_if(empty($common), sprintf('AttributeSeeder could not read %s/presets.json', $presets->get_base_url()));

        $attributes = app()->make(SampleDataImporter::class)->merge_attributes(
            $common['attributes'] ?? [],
            ...array_column($presets->get_industries(), 'attributes')
        );

        foreach ($attributes as $item) {
            // Two industries can name the same value, and the table allows a value once per attribute.
            $values = array_values(array_column($item['values'], null, 'value'));
            unset($item['values']);

            $attribute = Attribute::create($item);
            $attribute->values()->create_many($values);
        }

        Log::info('AttributeSeeder run successfully');
    }
}
