<?php

declare(strict_types=1);

namespace App\Tests\Integration\DrugCatalog\Infrastructure\Persistence;

use App\DrugCatalog\Domain\Model\TherapeuticClassMember;
use App\DrugCatalog\Domain\Port\TherapeuticClassRepositoryInterface;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineTherapeuticClassRepositoryTest extends KernelTestCase
{
    private TherapeuticClassRepositoryInterface $repository;
    private Connection $connection;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = self::getContainer();

        $repository = $container->get(TherapeuticClassRepositoryInterface::class);
        $connection = $container->get('doctrine.dbal.default_connection');

        \assert($repository instanceof TherapeuticClassRepositoryInterface);
        \assert($connection instanceof Connection);

        $this->repository = $repository;
        $this->connection = $connection;

        $this->connection->executeStatement('TRUNCATE TABLE therapeutic_class_members');
    }

    #[Test]
    public function it_persists_and_finds_classes_for_a_substance(): void
    {
        $this->repository->save(new TherapeuticClassMember('ANTIVITAMINES K', 'WARFARINE'));
        $this->repository->save(new TherapeuticClassMember('ANTICOAGULANTS ORAUX', 'WARFARINE'));
        $this->repository->save(new TherapeuticClassMember('ANTIVITAMINES K', 'FLUINDIONE'));

        $classes = $this->repository->findClassesForSubstance('WARFARINE');
        sort($classes);

        self::assertSame(['ANTICOAGULANTS ORAUX', 'ANTIVITAMINES K'], $classes);
    }

    #[Test]
    public function it_finds_substances_for_a_class(): void
    {
        $this->repository->save(new TherapeuticClassMember('ANTIVITAMINES K', 'WARFARINE'));
        $this->repository->save(new TherapeuticClassMember('ANTIVITAMINES K', 'FLUINDIONE'));
        $this->repository->save(new TherapeuticClassMember('ANTIVITAMINES K', 'ACENOCOUMAROL'));

        $substances = $this->repository->findSubstancesForClass('ANTIVITAMINES K');

        self::assertSame(['ACENOCOUMAROL', 'FLUINDIONE', 'WARFARINE'], $substances);
    }

    #[Test]
    public function it_is_idempotent_on_duplicate_save(): void
    {
        $this->repository->save(new TherapeuticClassMember('ANTIVITAMINES K', 'WARFARINE'));
        $this->repository->save(new TherapeuticClassMember('ANTIVITAMINES K', 'WARFARINE'));
        $this->repository->save(new TherapeuticClassMember('ANTIVITAMINES K', 'WARFARINE'));

        $count = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM therapeutic_class_members');
        self::assertSame(1, $count);
    }

    #[Test]
    public function it_uppercases_and_trims_both_fields(): void
    {
        $this->repository->save(new TherapeuticClassMember('  antivitamines k  ', '  warfarine  '));

        $classes = $this->repository->findClassesForSubstance('WARFARINE');
        self::assertSame(['ANTIVITAMINES K'], $classes);

        $substances = $this->repository->findSubstancesForClass('ANTIVITAMINES K');
        self::assertSame(['WARFARINE'], $substances);
    }

    #[Test]
    public function it_returns_empty_array_when_no_match(): void
    {
        self::assertSame([], $this->repository->findClassesForSubstance('UNKNOWN_SUBSTANCE'));
        self::assertSame([], $this->repository->findSubstancesForClass('UNKNOWN_CLASS'));
    }
}
