<?php declare(strict_types=1);

namespace Danilovl\SelectAutocompleterBundle\Service;

use Danilovl\SelectAutocompleterBundle\Interfaces\{
    AutocompleterInterface,
    AutocompleterContainerInterface
};
use Danilovl\SelectAutocompleterBundle\Exception\NotAutocompleterException;
use InvalidArgumentException;
use Symfony\Component\DependencyInjection\ContainerInterface;

class AutocompleterContainer implements AutocompleterContainerInterface
{
    /**
     * @var array<string, string>
     */
    private array $autocompleters = [];

    public function __construct(private readonly ContainerInterface $container) {}

    public function addAutocompleter(string $name, string $serviceName): void
    {
        if (isset($this->autocompleters[$name])) {
            $message = sprintf('Autocompleter "%s" is already registered', $name);

            throw new InvalidArgumentException($message);
        }

        $this->autocompleters[$name] = $serviceName;
    }

    public function replaceAutocompleter(string $name, string $serviceName): void
    {
        $this->autocompleters[$name] = $serviceName;
    }

    public function has(string $name): bool
    {
        return isset($this->autocompleters[$name]);
    }

    public function get(string $name): AutocompleterInterface
    {
        $serviceId = $this->autocompleters[$name] ?? null;
        if ($serviceId !== null) {
            /** @var object|AutocompleterInterface $service */
            $service = $this->container->get($serviceId);

            if (!$service instanceof AutocompleterInterface) {
                $message = sprintf('Service name "%s" does not implement "%s" interface. It should not be in the autocmpleter container.',
                    $serviceId,
                    AutocompleterInterface::class
                );

                throw new NotAutocompleterException($message);
            }

            return $service;
        }
        $notRegisteredMessage = sprintf('Autocompleter "%s" not registered', $name);

        throw new InvalidArgumentException($notRegisteredMessage);
    }
}
