<?php

declare(strict_types=1);

namespace App\Tests\Serializer;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * El API ignora sin avisar los campos que no están en config/serializer: deben ser los mismos del modelo.
 */
class ModelMappingTest extends TestCase
{
    /**
     * @dataProvider mappings
     */
    public function testMappingHasEveryModelProperty(string $file): void
    {
        foreach (Yaml::parseFile($file) as $class => $mapping) {
            $properties = array_map(static function (\ReflectionProperty $property): string {
                return $property->getName();
            }, (new \ReflectionClass($class))->getProperties());

            $this->assertEqualsCanonicalizing($properties, array_keys($mapping['properties']), $class);
        }
    }

    public function mappings(): iterable
    {
        foreach (glob(__DIR__.'/../../config/serializer/*.yml') as $file) {
            yield basename($file) => [$file];
        }
    }
}
