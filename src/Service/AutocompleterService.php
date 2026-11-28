<?php declare(strict_types=1);

namespace Danilovl\SelectAutocompleterBundle\Service;

use Danilovl\SelectAutocompleterBundle\Constant\VoterSupportConstant;
use Danilovl\SelectAutocompleterBundle\Interfaces\{
    AutocompleterInterface,
    AutocompleterContainerInterface
};
use Danilovl\SelectAutocompleterBundle\Exception\NotImplementedGrantedException;
use Danilovl\SelectAutocompleterBundle\Model\Autocompleter\AutocompleterQuery;
use Danilovl\SelectAutocompleterBundle\Model\SelectDataFormat\Result;
use Exception;
use LogicException;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

readonly class AutocompleterService
{
    public function __construct(
        private ContainerInterface $container,
        private AutocompleterContainerInterface $autocompleterContainer,
        private TokenStorageInterface $tokenStorage
    ) {}

    public function autocompeteFromRequest(Request $request, string $name): Result
    {
        $autocompleter = $this->getByName($name);

        $this->denyAccessUnlessGranted($autocompleter);

        return $autocompleter->autocomplete(AutocompleterQuery::fromRequest($request));
    }

    public function getByName(string $name): AutocompleterInterface
    {
        $has = $this->autocompleterContainer->has($name);
        if (!$has) {
            throw new NotFoundHttpException;
        }

        return $this->autocompleterContainer->get($name);
    }

    public function isGranted(AutocompleterInterface $autocompleter): int
    {
        $publicAccess = $autocompleter->getConfig()->security->publicAccess;
        if ($publicAccess) {
            return VoterInterface::ACCESS_ABSTAIN;
        }

        $voterName = $autocompleter->getConfig()->security->voter;
        $token = $this->tokenStorage->getToken();

        if ($token === null || $voterName === null) {
            return VoterInterface::ACCESS_DENIED;
        }

        /** @var VoterInterface $voter */
        $voter = $this->container->get($voterName);

        return $voter->vote(
            $token,
            $autocompleter,
            [VoterSupportConstant::GET_DATA]
        );
    }

    private function denyAccessUnlessGranted(AutocompleterInterface $autocompleter): void
    {
        try {
            $grantedStatus = $autocompleter->isGranted();
        } catch (NotImplementedGrantedException) {
            $grantedStatus = $this->isGranted($autocompleter);
        }

        $isPublic = $autocompleter->getConfig()->security->publicAccess;
        if (!$isPublic && $grantedStatus !== VoterInterface::ACCESS_GRANTED) {
            throw $this->createAccessDeniedException();
        }
    }

    private function createAccessDeniedException(
        string $message = 'Access Denied.',
        ?Exception $previous = null
    ): AccessDeniedException {
        if (!class_exists(AccessDeniedException::class)) {
            throw new LogicException('You can not use the "createAccessDeniedException" method if the Security component is not available. Try running "composer require symfony/security-bundle".');
        }

        return new AccessDeniedException($message, $previous);
    }
}
