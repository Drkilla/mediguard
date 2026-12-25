<?php

declare(strict_types=1);

namespace App\Tests\Functional\API;

use App\AlertDecision\Domain\Model\AlertId;
use App\AlertDecision\Domain\Model\ClinicalAlert;
use App\AlertDecision\Domain\Port\AlertRepositoryInterface;
use App\DrugCatalog\Domain\Model\Severity;
use App\SharedKernel\Domain\PatientId;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\Uuid;

final class AlertApiTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
    }

    #[Test]
    public function acknowledge_alert_returns_200(): void
    {
        $alertId = $this->raiseAlert();

        $this->client->request('POST', sprintf('/api/alerts/%s/acknowledge', $alertId), [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], (string) json_encode([
            'userId' => Uuid::v4()->toRfc4122(),
        ]));

        self::assertResponseStatusCodeSame(200);
    }

    #[Test]
    public function acknowledge_alert_with_missing_userId_returns_400(): void
    {
        $this->client->request('POST', sprintf('/api/alerts/%s/acknowledge', Uuid::v4()->toRfc4122()), [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], (string) json_encode([]));

        self::assertResponseStatusCodeSame(400);
    }

    #[Test]
    public function override_alert_returns_200(): void
    {
        $alertId = $this->raiseAlert();

        $this->client->request('POST', sprintf('/api/alerts/%s/override', $alertId), [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], (string) json_encode([
            'userId' => Uuid::v4()->toRfc4122(),
            'justification' => 'Patient sous surveillance renforcee, rapport benefice/risque favorable apres evaluation clinique complete',
        ]));

        self::assertResponseStatusCodeSame(200);
    }

    #[Test]
    public function override_alert_with_missing_fields_returns_400(): void
    {
        $this->client->request('POST', sprintf('/api/alerts/%s/override', Uuid::v4()->toRfc4122()), [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], (string) json_encode([
            'userId' => Uuid::v4()->toRfc4122(),
        ]));

        self::assertResponseStatusCodeSame(400);
    }

    #[Test]
    public function resolve_alert_returns_200(): void
    {
        $alertId = $this->raiseAlert();

        $this->client->request('POST', sprintf('/api/alerts/%s/resolve', $alertId), [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], (string) json_encode([
            'userId' => Uuid::v4()->toRfc4122(),
        ]));

        self::assertResponseStatusCodeSame(200);
    }

    #[Test]
    public function resolve_alert_with_missing_userId_returns_400(): void
    {
        $this->client->request('POST', sprintf('/api/alerts/%s/resolve', Uuid::v4()->toRfc4122()), [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], (string) json_encode([]));

        self::assertResponseStatusCodeSame(400);
    }

    #[Test]
    public function get_patient_alerts_returns_200_with_json_array(): void
    {
        $patientId = Uuid::v4()->toRfc4122();

        $this->raiseAlert($patientId);

        $this->client->request('GET', sprintf('/api/patients/%s/alerts', $patientId));

        self::assertResponseStatusCodeSame(200);

        $alerts = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertIsArray($alerts);
        self::assertCount(1, $alerts);
        self::assertSame($patientId, $alerts[0]['patientId']);
        self::assertSame('PENDING', $alerts[0]['status']);
        self::assertSame('CI', $alerts[0]['severity']);
    }

    #[Test]
    public function acknowledged_alert_stays_listed_with_its_new_status(): void
    {
        $patientId = Uuid::v4()->toRfc4122();
        $alertId = $this->raiseAlert($patientId);

        $this->changeAlert($alertId, 'acknowledge');

        self::assertSame([[$alertId, 'ACKNOWLEDGED']], $this->listedAlerts($patientId));
    }

    #[Test]
    public function overridden_and_resolved_alerts_are_no_longer_listed(): void
    {
        $patientId = Uuid::v4()->toRfc4122();
        $overridden = $this->raiseAlert($patientId);
        $resolved = $this->raiseAlert($patientId);
        $pending = $this->raiseAlert($patientId);

        $this->changeAlert($overridden, 'override', [
            'justification' => 'Patient sous surveillance renforcee, rapport benefice/risque favorable apres evaluation clinique complete',
        ]);
        $this->changeAlert($resolved, 'resolve');

        self::assertSame([[$pending, 'PENDING']], $this->listedAlerts($patientId));
    }

    #[Test]
    public function alerts_of_another_patient_are_not_listed(): void
    {
        $patientId = Uuid::v4()->toRfc4122();
        $this->raiseAlert();
        $first = $this->raiseAlert($patientId);
        $second = $this->raiseAlert($patientId);

        self::assertSame([[$second, 'PENDING'], [$first, 'PENDING']], $this->listedAlerts($patientId));
    }

    #[Test]
    public function get_patient_alerts_with_an_invalid_identifier_returns_empty_array(): void
    {
        self::assertSame([], $this->listedAlerts('inconnu'));
    }

    #[Test]
    public function get_patient_alerts_for_unknown_patient_returns_empty_array(): void
    {
        $this->client->request('GET', sprintf('/api/patients/%s/alerts', Uuid::v4()->toRfc4122()));

        self::assertResponseStatusCodeSame(200);

        $alerts = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertSame([], $alerts);
    }

    /**
     * @param array<string, string> $payload
     */
    private function changeAlert(string $alertId, string $transition, array $payload = []): void
    {
        $this->client->request('POST', sprintf('/api/alerts/%s/%s', $alertId, $transition), [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], (string) json_encode(['userId' => Uuid::v4()->toRfc4122()] + $payload));

        self::assertResponseStatusCodeSame(200);
    }

    /**
     * @return list<array{string, string}>
     */
    private function listedAlerts(string $patientId): array
    {
        $this->client->request('GET', sprintf('/api/patients/%s/alerts', $patientId));
        self::assertResponseStatusCodeSame(200);

        /** @var list<array{alertId: string, status: string}> $alerts */
        $alerts = json_decode((string) $this->client->getResponse()->getContent(), true);

        return array_map(static fn (array $alert): array => [$alert['alertId'], $alert['status']], $alerts);
    }

    private function raiseAlert(?string $patientId = null): string
    {
        $alertId = AlertId::generate();
        $patientId ??= Uuid::v4()->toRfc4122();

        $alert = ClinicalAlert::raise(
            $alertId,
            PatientId::fromString($patientId),
            'WARFARINE',
            'FLUCONAZOLE',
            Severity::CI,
            'Risque hemorragique majeur par inhibition du metabolisme de la warfarine',
        );

        $repository = self::getContainer()->get(AlertRepositoryInterface::class);
        \assert($repository instanceof AlertRepositoryInterface);

        $repository->save($alert);

        return $alertId->toString();
    }
}
