<?php declare(strict_types=1);

namespace Danilovl\SelectAutocompleterBundle\Exception;

use BadMethodCallException;

class NotImplementedMethodException extends BadMethodCallException
{
    public function __construct(string $method)
    {
        $message = sprintf('Need implement logic for method "%s', $method);
        parent::__construct($message);
    }
}
