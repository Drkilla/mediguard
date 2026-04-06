<?php

declare(strict_types=1);

namespace App\Tests\Functional\API;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\Uuid;

final class InteractionApiTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
    }

    #[Test]
    public function get_patient_interactions_returns_200_with_empty_array_for_unknown_patient(): void
    {
        $this->client->request('GET', sprintf('/api/patients/%s/interactions', Uuid::v4()->toRfc4122()));

        self::assertResponseStatusCodeSame(200);

        $interactions = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertSame([], $interactions);
    }
}
