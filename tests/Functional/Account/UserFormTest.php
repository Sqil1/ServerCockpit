<?php

declare(strict_types=1);

namespace App\Tests\Functional\Account;

use App\Entity\User;
use App\Tests\Support\FunctionalTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class UserFormTest extends FunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->client->loginUser($this->findUser(self::ADMIN));
    }

    public function testEditingAnAccountKeepsItsRoles(): void
    {
        $this->createUser('second@example.com', ['ROLE_ADMIN']);

        $form = $this->editForm('second@example.com');
        $form['user[firstName]'] = 'Dominique';
        $this->client->submit($form);

        self::assertResponseRedirects();
        $user = $this->findUser('second@example.com');
        self::assertSame('Dominique', $user->getFirstName());
        self::assertTrue($user->isAdmin());
    }

    public function testAnAccountCanBeSetInactiveAndActiveAgain(): void
    {
        foreach ([false, true] as $active) {
            $form = $this->editForm(self::USER);
            // On choisit par le texte affiché, comme une personne.
            $this->selectByLabel($form, 'user[isActive]', $active ? 'Actif' : 'Inactif');
            $this->client->submit($form);

            self::assertResponseRedirects();
            self::assertSame($active, $this->findUser(self::USER)->isActive());
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badPasswords(): iterable
    {
        yield 'vide' => [''];
        yield 'un caractère' => ['a'];
        yield 'onze caractères' => ['abcdefghijk'];
    }

    #[DataProvider('badPasswords')]
    public function testCreationRefusesABadPassword(string $password): void
    {
        $this->client->submit($this->newForm($password));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('.invalid-feedback');
        self::assertNull($this->entityManager()->getRepository(User::class)->findOneBy(['email' => 'nouveau@example.com']));
    }

    public function testCreationAcceptsTwelveCharacters(): void
    {
        $this->client->submit($this->newForm('abcdefghijkl'));

        self::assertResponseRedirects();
        self::assertTrue($this->passwordIs('nouveau@example.com', 'abcdefghijkl'));
    }

    public function testEditingRefusesAShortPasswordAndKeepsTheOldOneWhenEmpty(): void
    {
        $this->createUser('second@example.com');

        $form = $this->editForm('second@example.com');
        $form['user[plainPassword]'] = 'a';
        $this->client->submit($form);
        self::assertResponseStatusCodeSame(422);
        self::assertTrue($this->passwordIs('second@example.com', self::PASSWORD));

        $this->client->submit($this->editForm('second@example.com'));
        self::assertResponseRedirects();
        self::assertTrue($this->passwordIs('second@example.com', self::PASSWORD));
    }

    public function testEmptyFieldsGiveAMessageNotAnError(): void
    {
        $form = $this->newForm('abcdefghijkl');
        $form['user[email]'] = '';
        $form['user[username]'] = '';
        $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
    }

    /**
     * @return iterable<string, array{string|null}>
     */
    public static function badStates(): iterable
    {
        yield 'absent' => [null];
        yield 'vide' => [''];
        yield 'inconnu' => ['peut-être'];
    }

    #[DataProvider('badStates')]
    public function testAFormWithoutAValidStateIsRefused(?string $state): void
    {
        $user = $this->createUser('second@example.com', active: false);
        foreach ([$this->url('app_user_edit', ['id' => $user->getId()]), $this->url('app_user_new')] as $url) {
            $values = $this->client->request('GET', $url)->filter('form[name=user]')->form()->getPhpValues();
            $values['user'] = ['email' => 'autre@example.com', 'username' => 'autre', 'firstName' => 'Noa', 'lastName' => 'Fictif', 'plainPassword' => 'abcdefghijkl'] + $values['user'];
            unset($values['user']['isActive']);
            if (null !== $state) {
                $values['user']['isActive'] = $state;
            }
            $this->client->request('POST', $url, $values);

            self::assertResponseStatusCodeSame(422, $url);
            self::assertSelectorTextContains('.invalid-feedback', 'Choisissez');
        }

        self::assertFalse($this->findUser('second@example.com')->isActive());
        self::assertNull($this->entityManager()->getRepository(User::class)->findOneBy(['email' => 'autre@example.com']));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function filters(): iterable
    {
        yield 'actif' => ['Actif', [self::ADMIN, self::USER]];
        yield 'inactif' => ['Inactif', ['parti@example.com']];
        yield 'tous' => ['Tous les statuts', [self::ADMIN, 'parti@example.com', self::USER]];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('filters')]
    public function testActiveFilter(string $label, array $expected): void
    {
        $this->createUser('parti@example.com', active: false);

        $crawler = $this->client->request('GET', $this->url('app_user_index'));
        $form = $crawler->filter('.search-filters form')->form();
        $this->selectByLabel($form, 'isActive', $label);
        $crawler = $this->client->submit($form);

        $emails = $crawler->filter('.user-table tbody tr td:first-child')->each(static fn ($cell) => trim($cell->text()));
        sort($emails);
        sort($expected);
        self::assertSame($expected, $emails);
    }

    private function editForm(string $email): Form
    {
        $id = $this->findUser($email)->getId();
        $crawler = $this->client->request('GET', $this->url('app_user_edit', ['id' => $id]));
        self::assertResponseIsSuccessful();

        return $crawler->filter('form[name=user]')->form();
    }

    private function newForm(string $password): Form
    {
        $crawler = $this->client->request('GET', $this->url('app_user_new'));

        return $crawler->filter('form[name=user]')->form([
            'user[email]' => 'nouveau@example.com',
            'user[username]' => 'nouveau',
            'user[firstName]' => 'Noa',
            'user[lastName]' => 'Fictif',
            'user[plainPassword]' => $password,
        ]);
    }

    private function selectByLabel(Form $form, string $field, string $label): void
    {
        $value = $this->client->getCrawler()->filter(\sprintf('[name="%s"] option', $field))
            ->reduce(static fn ($option) => trim($option->text()) === $label)->attr('value');
        $form[$field] = (string) $value;
    }

    private function passwordIs(string $email, string $password): bool
    {
        return static::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($this->findUser($email), $password);
    }
}
