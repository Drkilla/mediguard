<?php

declare(strict_types=1);

namespace App\Tests\Functional\API;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class DrugSearchApiTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
    }

    #[Test]
    public function search_drugs_without_query_returns_400(): void
    {
        $this->client->request('GET', '/api/drugs/search');

        self::assertResponseStatusCodeSame(400);

        $response = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertArrayHasKey('error', $response);
    }

    #[Test]
    public function search_drugs_returns_200_with_json_array(): void
    {
        $this->client->request('GET', '/api/drugs/search?q=doliprane');

        self::assertResponseStatusCodeSame(200);

        $drugs = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertIsArray($drugs);
    }
}
