<?php

namespace App\DataFixtures;

use App\Entity\User;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class TestUserFixtures extends Fixture
{
    // Mots de passe fictifs, réservés aux tests et au développement.
    public const ADMIN_PASSWORD = 'mot-fictif-admin';
    public const USER_PASSWORD = 'mot-fictif-simple';

    public function __construct(
        private UserPasswordHasherInterface $passwordHasher,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        $admin = new User();
        $admin->setUsername('admin');
        $admin->setEmail('admin@example.com');
        $admin->setFirstName('Alice');
        $admin->setLastName('Fictive');
        $admin->setRoles(['ROLE_ADMIN']);

        $hashedPassword = $this->passwordHasher->hashPassword(
            $admin,
            self::ADMIN_PASSWORD
        );
        $admin->setPassword($hashedPassword);

        $admin->setIsLocked(false);
        $admin->setLoginAttempts(0);

        $manager->persist($admin);

        $user = new User();
        $user->setUsername('user');
        $user->setEmail('user@example.com');
        $user->setFirstName('Bob');
        $user->setLastName('Fictif');
        $user->setRoles(['ROLE_USER']);

        $hashedPassword = $this->passwordHasher->hashPassword(
            $user,
            self::USER_PASSWORD
        );
        $user->setPassword($hashedPassword);

        $user->setIsLocked(false);
        $user->setLoginAttempts(0);

        $manager->persist($user);

        $manager->flush();
    }
}
