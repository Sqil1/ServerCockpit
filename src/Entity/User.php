<?php

namespace App\Entity;

use App\Repository\UserRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\EquatableInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: '`user`')]
#[UniqueEntity(fields: ['email'], message: 'Un compte avec cet email existe déjà')]
#[UniqueEntity(fields: ['username'], message: 'Ce nom d\'utilisateur est déjà pris', repositoryMethod: 'findSameUsername')]
class User implements UserInterface, PasswordAuthenticatedUserInterface, EquatableInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180, unique: true)]
    #[Assert\NotBlank(message: 'L\'email ne peut pas être vide')]
    #[Assert\Email(message: 'Veuillez saisir un email valide')]
    private ?string $email = null;

    // Unique sans tenir compte des majuscules ni des accents : l'index est dans la migration.
    #[ORM\Column(length: 50)]
    #[Assert\NotBlank(message: 'Le nom d\'utilisateur ne peut pas être vide')]
    #[Assert\Length(
        min: 3,
        max: 50,
        minMessage: 'Le nom d\'utilisateur doit faire au moins {{ limit }} caractères'
    )]
    private ?string $username = null;

    #[ORM\Column]
    private array $roles = [];

    #[ORM\Column]
    private ?string $password = null;

    #[ORM\Column(length: 100, nullable: true)]
    #[Assert\NotBlank(message: 'Le prénom est obligatoire')]
    #[Assert\Length(max: 100, maxMessage: 'Le prénom ne peut pas dépasser {{ limit }} caractères')]
    private ?string $firstName = null;

    #[ORM\Column(length: 100, nullable: true)]
    #[Assert\NotBlank(message: 'Le nom est obligatoire')]
    #[Assert\Length(max: 100, maxMessage: 'Le nom ne peut pas dépasser {{ limit }} caractères')]
    private ?string $lastName = null;

    #[ORM\Column(type: Types::BOOLEAN)]
    private bool $isActive = true;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastLoginAt = null;

    // === CHAMPS D'AUDIT ===
    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(name: 'usr_cre', referencedColumnName: 'id', nullable: true)]
    private ?self $usrCre = null;

    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(name: 'usr_upd', referencedColumnName: 'id', nullable: true)]
    private ?self $usrUpd = null;

    #[ORM\Column(name: 'dat_cre', type: Types::DATETIME_IMMUTABLE)]
    private ?\DateTimeImmutable $datCre = null;

    #[ORM\Column(name: 'dat_upd', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $datUpd = null;

    #[ORM\Column(type: 'integer', options: ['default' => 0])]
    private int $loginAttempts = 0;

    #[ORM\Column(type: Types::BOOLEAN)]
    private bool $isLocked = false;

    #[ORM\Column(type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $lastLogin = null;

    public function __construct()
    {
        $this->datCre = new \DateTimeImmutable();
        $this->roles = ['ROLE_USER'];
    }

    // === GETTERS/SETTERS DE BASE ===
    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    /**
     * Toujours en minuscules : « Admin@Example.com » et « admin@example.com » sont le même compte.
     */
    public function setEmail(string $email): static
    {
        $this->email = mb_strtolower($email, 'UTF-8');

        return $this;
    }

    public function getUsername(): ?string
    {
        return $this->username;
    }

    public function setUsername(string $username): static
    {
        $this->username = $username;

        return $this;
    }

    public function getUserIdentifier(): string
    {
        return (string) $this->email;
    }

    public function getRoles(): array
    {
        $roles = $this->roles;
        $roles[] = 'ROLE_USER';

        return array_values(array_unique($roles));
    }

    public function setRoles(array $roles): static
    {
        $this->roles = $roles;

        return $this;
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function setPassword(string $password): static
    {
        $this->password = $password;

        return $this;
    }

    public function getFirstName(): ?string
    {
        return $this->firstName;
    }

    public function setFirstName(?string $firstName): static
    {
        $this->firstName = $firstName;

        return $this;
    }

    public function getLastName(): ?string
    {
        return $this->lastName;
    }

    public function setLastName(?string $lastName): static
    {
        $this->lastName = $lastName;

        return $this;
    }

    public function getFullName(): string
    {
        $name = trim(($this->firstName ?? '').' '.($this->lastName ?? ''));

        return $name ?: $this->username;
    }

    public function isActive(): bool
    {
        return true === $this->isActive;
    }

    public function setIsActive(bool $isActive): static
    {
        $this->isActive = $isActive;

        return $this;
    }

    public function getLastLoginAt(): ?\DateTimeImmutable
    {
        return $this->lastLoginAt;
    }

    public function setLastLoginAt(?\DateTimeImmutable $lastLoginAt): static
    {
        $this->lastLoginAt = $lastLoginAt;

        return $this;
    }

    // === MÉTHODES D'AUDIT ===
    public function getUsrCre(): ?self
    {
        return $this->usrCre;
    }

    public function setUsrCre(?self $usrCre): static
    {
        $this->usrCre = $usrCre;

        return $this;
    }

    public function getUsrUpd(): ?self
    {
        return $this->usrUpd;
    }

    public function setUsrUpd(?self $usrUpd): static
    {
        $this->usrUpd = $usrUpd;

        return $this;
    }

    public function getDatCre(): ?\DateTimeImmutable
    {
        return $this->datCre;
    }

    public function setDatCre(\DateTimeImmutable $datCre): static
    {
        $this->datCre = $datCre;

        return $this;
    }

    public function getDatUpd(): ?\DateTimeImmutable
    {
        return $this->datUpd;
    }

    public function setDatUpd(?\DateTimeImmutable $datUpd): static
    {
        $this->datUpd = $datUpd;

        return $this;
    }

    public function getIsLocked(): ?bool
    {
        return $this->isLocked;
    }

    public function setIsLocked(?bool $isLocked): static
    {
        $this->isLocked = $isLocked;

        return $this;
    }

    public function unlock(): void
    {
        $this->isLocked = false;
        $this->resetLoginAttempts();
    }

    public function getLoginAttempts(): int
    {
        return $this->loginAttempts;
    }

    public function setLoginAttempts(int $loginAttempts): static
    {
        $this->loginAttempts = $loginAttempts;

        return $this;
    }

    public function incrementLoginAttempts(): void
    {
        ++$this->loginAttempts;
    }

    public function resetLoginAttempts(): void
    {
        $this->loginAttempts = 0;
    }

    public function lock(): void
    {
        $this->isLocked = true;
    }

    public function isLocked(): bool
    {
        return true === $this->isLocked;
    }

    public function getLastLogin(): ?\DateTimeInterface
    {
        return $this->lastLogin;
    }

    public function setLastLogin(?\DateTimeInterface $lastLogin): self
    {
        $this->lastLogin = $lastLogin;

        return $this;
    }

    /**
     * Comparé à chaque requête : une différence ferme la session en cours.
     */
    public function isEqualTo(UserInterface $user): bool
    {
        return $user instanceof self
            && $this->getUserIdentifier() === $user->getUserIdentifier()
            && $this->password === $user->password
            && $this->getSecurityState() === $user->getSecurityState();
    }

    /**
     * Résume ce qui donne accès : état et rôles. Sert aussi à signer « Se souvenir de moi ».
     */
    public function getSecurityState(): string
    {
        $roles = $this->getRoles();
        sort($roles);

        return \sprintf('%d|%d|%s', $this->isActive, $this->isLocked, implode(',', $roles));
    }

    /**
     * Encore demandée par l'interface en 7.4, retirée en 8.0. Aucun mot de passe en clair n'est gardé ici.
     */
    #[\Deprecated]
    public function eraseCredentials(): void
    {
    }

    public function __toString(): string
    {
        return $this->getFullName().' ('.$this->username.')';
    }

    public function hasRole(string $role): bool
    {
        return in_array($role, $this->getRoles());
    }

    public function isAdmin(): bool
    {
        return $this->hasRole('ROLE_ADMIN');
    }
}
