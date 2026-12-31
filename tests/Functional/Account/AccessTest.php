<?php

declare(strict_types=1);

namespace App\Tests\Functional\Account;

use App\Tests\Support\FunctionalTestCase;

final class AccessTest extends FunctionalTestCase
{
    public function testSimpleUserCannotEditAnAccount(): void
    {
        $target = $this->findUser(self::USER);
        $this->client->loginUser($target);

        $this->client->request('GET', $this->url('app_user_edit', ['id' => $target->getId()]));
        self::assertResponseStatusCodeSame(403);

        $this->client->request('POST', $this->url('app_user_edit', ['id' => $target->getId()]), ['user' => ['roles' => ['ROLE_ADMIN']]]);
        self::assertResponseStatusCodeSame(403);
        self::assertFalse($this->findUser(self::USER)->isAdmin());
    }

    public function testSimpleUserReadsTheMonitoringApi(): void
    {
        $this->client->loginUser($this->findUser(self::USER));
        $this->client->request('GET', $this->url('dashboard_api_system_stats'));

        self::assertResponseIsSuccessful();
    }
}
