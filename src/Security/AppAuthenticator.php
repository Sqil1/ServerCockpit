<?php

namespace App\Security;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractLoginFormAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\CsrfTokenBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\PasswordUpgradeBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\RememberMeBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\PasswordCredentials;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\SecurityRequestAttributes;
use Symfony\Component\Security\Http\Util\TargetPathTrait;

class AppAuthenticator extends AbstractLoginFormAuthenticator
{
    use TargetPathTrait;

    public const LOGIN_ROUTE = 'app_login';

    public function __construct(
        private UrlGeneratorInterface $urlGenerator,
        private UserRepository $userRepository,
        private EntityManagerInterface $entityManager,
        private PasswordHasherFactoryInterface $hasherFactory,
        private PasswordHashUpgrader $passwordUpgrader,
    ) {
    }

    public function authenticate(Request $request): Passport
    {
        $email = $this->readEmail($request);
        $password = $request->request->getString('_password');

        $request->getSession()->set(SecurityRequestAttributes::LAST_USERNAME, $email);

        // Pas d'exceptions personnalisées - laissons Symfony gérer
        return new Passport(
            new UserBadge($email, fn (string $identifier): ?User => $this->findUser($identifier, $password)),
            new PasswordCredentials($password),
            [
                new CsrfTokenBadge('authenticate', $request->request->get('_csrf_token')),
                new RememberMeBadge(),
                new PasswordUpgradeBadge($password, $this->passwordUpgrader),
            ]
        );
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        // Simple compteur, montré à l'administrateur. Il ne verrouille rien : voir rate_limiter.yaml.
        $user = $this->userRepository->findOneBy(['email' => $this->readEmail($request)]);

        if ($user && !$exception instanceof TooManyLoginAttemptsAuthenticationException) {
            $user->incrementLoginAttempts();
            $this->entityManager->flush();
        }

        return parent::onAuthenticationFailure($request, $exception);
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        /** @var User $user */
        $user = $token->getUser();

        if ($user instanceof User) {
            $user->resetLoginAttempts();
            $user->setLastLogin(new \DateTime());
            $this->entityManager->flush();
        }

        $targetPath = $this->getTargetPath($request->getSession(), $firewallName);

        // Une page restée ouverte appelle l'API : après la connexion, on veut une page, pas du JSON.
        if ($targetPath && !str_contains($targetPath, '/api/')) {
            return new RedirectResponse($targetPath);
        }

        return new RedirectResponse($this->urlGenerator->generate('dashboard_index'));
    }

    /**
     * Un compte inconnu coûte le même calcul qu'un mauvais mot de passe.
     */
    private function findUser(string $email, #[\SensitiveParameter] string $password): ?User
    {
        $user = $this->userRepository->findOneBy(['email' => $email]);

        // Vide ou trop long : Symfony refuse sans calcul, compte connu ou non.
        if (null === $user && '' !== $password && \strlen($password) <= PasswordHasherInterface::MAX_PASSWORD_LENGTH) {
            $this->hasherFactory->getPasswordHasher(User::class)->hash($password);
        }

        return $user;
    }

    private function readEmail(Request $request): string
    {
        // Des octets invalides feraient échouer la recherche en base.
        return mb_strtolower(trim(mb_scrub($request->request->getString('_username'), 'UTF-8')), 'UTF-8');
    }

    protected function getLoginUrl(Request $request): string
    {
        return $this->urlGenerator->generate(self::LOGIN_ROUTE);
    }
}
