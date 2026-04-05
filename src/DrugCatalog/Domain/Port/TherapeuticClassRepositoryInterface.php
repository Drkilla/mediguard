<?php

declare(strict_types=1);

namespace App\DrugCatalog\Domain\Port;

use App\DrugCatalog\Domain\Model\TherapeuticClassMember;

/**
 * Port de lecture/ecriture du mapping classe therapeutique -> substance.
 *
 * Alimente par l'import du Thesaurus ANSM (parenthetiques sous protagonistes).
 * Interroge par InteractionAnalysis pour resoudre une DCI -> classes -> interactions.
 */
interface TherapeuticClassRepositoryInterface
{
    /**
     * Persiste un couple (classe, substance). Idempotent : les doublons sont ignores.
     */
    public function save(TherapeuticClassMember $member): void;

    /**
     * Toutes les classes therapeutiques auxquelles appartient une substance donnee.
     *
     * @return list<string>
     */
    public function findClassesForSubstance(string $substance): array;

    /**
     * Toutes les substances membres d'une classe therapeutique donnee.
     *
     * @return list<string>
     */
    public function findSubstancesForClass(string $className): array;
}
