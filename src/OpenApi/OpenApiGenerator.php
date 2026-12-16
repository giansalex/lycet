<?php

declare(strict_types=1);

namespace App\OpenApi;

use App\Serializer\ContenedorHandler;
use JMS\Serializer\Metadata\PropertyMetadata;
use Metadata\MetadataFactoryInterface;
use Symfony\Component\Yaml\Yaml;

/**
 * Construye la especificación OpenAPI combinando:
 *  - config/openapi/base.yaml: info, paths, respuestas y schemas que no son modelos (editado a mano).
 *  - config/serializer/*.yml: el mapeo JMS de los modelos de Greenter, del que se generan
 *    los schemas. Es el mismo metadata que usa la API para deserializar, así que la
 *    documentación no puede quedar desfasada respecto a los campos aceptados.
 */
class OpenApiGenerator
{
    private const MODEL_NAMESPACE = 'Greenter\\Model\\';
    private const SCHEMA_REF = '#/components/schemas/';

    /**
     * Tipos de handlers JMS propios (src/Serializer) que no son clases.
     */
    private const CUSTOM_TYPES = [
        ContenedorHandler::TYPE => [
            'type' => 'array',
            'description' => 'Cada elemento puede ser un Contenedor {numero, precinto} o un string (precinto, formato anterior).',
            'items' => ['oneOf' => [['type' => 'string'], ['$ref' => self::SCHEMA_REF . 'Contenedor']]],
        ],
    ];

    /**
     * @var MetadataFactoryInterface
     */
    private $metadataFactory;

    /**
     * @var string
     */
    private $serializerDir;

    /**
     * @var string
     */
    private $baseFile;

    public function __construct(MetadataFactoryInterface $metadataFactory, string $serializerDir, string $baseFile)
    {
        $this->metadataFactory = $metadataFactory;
        $this->serializerDir = $serializerDir;
        $this->baseFile = $baseFile;
    }

    public function generate(): array
    {
        $spec = Yaml::parseFile($this->baseFile);
        $schemas = $models = $this->buildModelSchemas();

        // Lo declarado en base.yaml enriquece (description, example...) o agrega schemas.
        foreach ($spec['components']['schemas'] ?? [] as $name => $schema) {
            $schemas[$name] = isset($schemas[$name]) ? array_replace_recursive($schemas[$name], $schema) : $schema;
        }
        $spec['components']['schemas'] = $schemas;

        return $this->removeUnusedModels($spec, array_keys($models));
    }

    public function dump(): string
    {
        $yaml = Yaml::dump(
            $this->generate(),
            20,
            2,
            Yaml::DUMP_EMPTY_ARRAY_AS_SEQUENCE | Yaml::DUMP_MULTI_LINE_LITERAL_BLOCK
        );

        // OpenAPI exige los códigos de respuesta entre comillas ("200"); Yaml::dump los deja como enteros.
        return preg_replace('/^(\s+)([1-5]\d\d):$/m', '$1"$2":', $yaml);
    }

    private function buildModelSchemas(): array
    {
        $schemas = [];
        foreach (glob($this->serializerDir . '/*.yml') as $file) {
            $class = self::MODEL_NAMESPACE . str_replace('.', '\\', basename($file, '.yml'));
            $reflection = new \ReflectionClass($class);
            $name = $reflection->getShortName();
            if (isset($schemas[$name])) {
                throw new \LogicException(sprintf('Schema duplicado "%s" (%s).', $name, $class));
            }

            $properties = [];
            /** @var PropertyMetadata $property */
            foreach ($this->metadataFactory->getMetadataForClass($class)->propertyMetadata as $key => $property) {
                if ($property->type === null) {
                    continue; // propiedad del modelo que no está mapeada en config/serializer
                }
                $properties[$property->serializedName ?: $key] = $this->mapType($property->type, $class . '::' . $key);
            }
            ksort($properties);

            $schemas[$name] = ['type' => 'object', 'properties' => $properties];
        }
        ksort($schemas);

        return $schemas;
    }

    /**
     * Quita los modelos que nadie referencia, como las clases base (BaseSale) cuyas
     * propiedades JMS ya fusiona en las clases hijas.
     */
    private function removeUnusedModels(array $spec, array $models): array
    {
        do {
            $json = json_encode($spec, JSON_UNESCAPED_SLASHES);
            $unused = array_filter($models, function (string $name) use ($spec, $json): bool {
                return isset($spec['components']['schemas'][$name])
                    && strpos($json, '"' . self::SCHEMA_REF . $name . '"') === false;
            });
            foreach ($unused as $name) {
                unset($spec['components']['schemas'][$name]);
            }
        } while ($unused);

        return $spec;
    }

    private function mapType(array $type, string $context): array
    {
        $name = $type['name'];
        if (isset(self::CUSTOM_TYPES[$name])) {
            return self::CUSTOM_TYPES[$name];
        }

        switch ($name) {
            case 'string':
                return ['type' => 'string'];
            case 'int':
            case 'integer':
                return ['type' => 'integer'];
            case 'float':
            case 'double':
                return ['type' => 'number', 'format' => 'float'];
            case 'bool':
            case 'boolean':
                return ['type' => 'boolean'];
            case 'DateTime':
            case 'DateTimeInterface':
            case 'DateTimeImmutable':
                return ['type' => 'string', 'format' => 'date-time'];
            case 'array':
                if (empty($type['params'])) {
                    break;
                }

                return ['type' => 'array', 'items' => $this->mapType($type['params'][0], $context)];
        }

        if (strpos($name, self::MODEL_NAMESPACE) === 0) {
            return ['$ref' => self::SCHEMA_REF . (new \ReflectionClass($name))->getShortName()];
        }

        // Falla explícitamente para que un tipo nuevo no quede mal documentado en silencio.
        throw new \LogicException(sprintf('Tipo JMS "%s" no soportado en %s; agrégalo en %s.', $name, $context, self::class));
    }
}
