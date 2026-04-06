<?php

declare(strict_types=1);

namespace App\Tests\Functional\API;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\Uuid;

final class TreatmentApiTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
    }

    #[Test]
    public function add_treatment_returns_201(): void
    {
        $patientId = Uuid::v4()->toRfc4122();
        $treatmentId = Uuid::v4()->toRfc4122();

        $this->client->request('POST', sprintf('/api/patients/%s/treatments', $patientId), [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], (string) json_encode([
            'treatmentId' => $treatmentId,
            'drugCisCode' => '61266250',
            'drugDenomination' => 'DOLIPRANE 1000 mg, comprime',
            'activeSubstances' => ['PARACETAMOL'],
            'dose' => '1000 mg',
            'frequency' => '3 fois par jour',
            'route' => 'orale',
        ]));

        self::assertResponseStatusCodeSame(201);
    }

    #[Test]
    public function add_treatment_with_missing_fields_returns_400(): void
    {
        $patientId = Uuid::v4()->toRfc4122();

        $this->client->request('POST', sprintf('/api/patients/%s/treatments', $patientId), [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], (string) json_encode([
            'treatmentId' => Uuid::v4()->toRfc4122(),
        ]));

        self::assertResponseStatusCodeSame(400);

        $response = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertArrayHasKey('error', $response);
    }

    #[Test]
    public function get_active_treatments_returns_200_with_json_array(): void
    {
        $patientId = Uuid::v4()->toRfc4122();
        $treatmentId = Uuid::v4()->toRfc4122();

        $this->addTreatment($patientId, $treatmentId);

        $this->client->request('GET', sprintf('/api/patients/%s/treatments', $patientId));

        self::assertResponseStatusCodeSame(200);

        $treatments = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertIsArray($treatments);
        self::assertCount(1, $treatments);
        self::assertSame($treatmentId, $treatments[0]['treatmentId']);
        self::assertSame('active', $treatments[0]['status']);
        self::assertSame('1000 mg', $treatments[0]['dose']);
    }

    #[Test]
    public function get_active_treatments_for_unknown_patient_returns_empty_array(): void
    {
        $this->client->request('GET', sprintf('/api/patients/%s/treatments', Uuid::v4()->toRfc4122()));

        self::assertResponseStatusCodeSame(200);

        $treatments = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertSame([], $treatments);
    }

    #[Test]
    public function stop_treatment_returns_200(): void
    {
        $patientId = Uuid::v4()->toRfc4122();
        $treatmentId = Uuid::v4()->toRfc4122();

        $this->addTreatment($patientId, $treatmentId);

        $this->client->request('POST', sprintf('/api/patients/%s/treatments/%s/stop', $patientId, $treatmentId), [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], (string) json_encode([
            'reason' => 'Effet indesirable hepatique detecte',
            'stoppedBy' => Uuid::v4()->toRfc4122(),
        ]));

        self::assertResponseStatusCodeSame(200);

        // Verify treatment no longer in active list
        $this->client->request('GET', sprintf('/api/patients/%s/treatments', $patientId));
        $treatments = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertSame([], $treatments);
    }

    #[Test]
    public function stop_treatment_with_missing_fields_returns_400(): void
    {
        $patientId = Uuid::v4()->toRfc4122();

        $this->client->request('POST', sprintf('/api/patients/%s/treatments/%s/stop', $patientId, Uuid::v4()->toRfc4122()), [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], (string) json_encode([]));

        self::assertResponseStatusCodeSame(400);
    }

    #[Test]
    public function modify_posology_returns_200(): void
    {
        $patientId = Uuid::v4()->toRfc4122();
        $treatmentId = Uuid::v4()->toRfc4122();

        $this->addTreatment($patientId, $treatmentId);

        $this->client->request('POST', sprintf('/api/patients/%s/treatments/%s/modify-posology', $patientId, $treatmentId), [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], (string) json_encode([
            'dose' => '500 mg',
            'frequency' => '2 fois par jour',
            'route' => 'orale',
            'reason' => 'Ajustement posologique suite INR trop eleve',
            'modifiedBy' => Uuid::v4()->toRfc4122(),
        ]));

        self::assertResponseStatusCodeSame(200);

        // Verify posology updated
        $this->client->request('GET', sprintf('/api/patients/%s/treatments', $patientId));
        $treatments = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertSame('500 mg', $treatments[0]['dose']);
    }

    #[Test]
    public function modify_posology_with_missing_fields_returns_400(): void
    {
        $patientId = Uuid::v4()->toRfc4122();

        $this->client->request('POST', sprintf('/api/patients/%s/treatments/%s/modify-posology', $patientId, Uuid::v4()->toRfc4122()), [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], (string) json_encode(['dose' => '500 mg']));

        self::assertResponseStatusCodeSame(400);
    }

    private function addTreatment(string $patientId, string $treatmentId): void
    {
        $this->client->request('POST', sprintf('/api/patients/%s/treatments', $patientId), [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], (string) json_encode([
            'treatmentId' => $treatmentId,
            'drugCisCode' => '61266250',
            'drugDenomination' => 'DOLIPRANE 1000 mg, comprime',
            'activeSubstances' => ['PARACETAMOL'],
            'dose' => '1000 mg',
            'frequency' => '3 fois par jour',
            'route' => 'orale',
        ]));
    }
}
