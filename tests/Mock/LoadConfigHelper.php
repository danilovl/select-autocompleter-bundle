<?php declare(strict_types=1);

namespace Danilovl\SelectAutocompleterBundle\Tests\Mock;

use Symfony\Component\Yaml\Yaml;

class LoadConfigHelper
{
    public static function localTestData(): array
    {
        $path = __DIR__ . DIRECTORY_SEPARATOR . 'test.yaml';

        /** @var array $result */
        $result = Yaml::parseFile($path);

        return $result;
    }
}
