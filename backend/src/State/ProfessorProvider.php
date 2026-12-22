<?php

namespace App\State;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Entity\Professor;
use App\Service\ReportFlag;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Lectura estándar de Doctrine (con ProfessorVisibilityExtension) más el aviso
 * público de denuncia pendiente, en una sola consulta por página.
 *
 * @implements ProviderInterface<Professor>
 */
final class ProfessorProvider implements ProviderInterface
{
    /**
     * @param ProviderInterface<Professor> $itemProvider
     * @param ProviderInterface<Professor> $collectionProvider
     */
    public function __construct(
        #[Autowire(service: 'api_platform.doctrine.orm.state.item_provider')]
        private readonly ProviderInterface $itemProvider,
        #[Autowire(service: 'api_platform.doctrine.orm.state.collection_provider')]
        private readonly ProviderInterface $collectionProvider,
        private readonly ReportFlag $reportFlag,
    ) {
    }

    /**
     * @return iterable<Professor>|Professor|null
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): iterable|object|null
    {
        if ($operation instanceof CollectionOperationInterface) {
            /** @var iterable<Professor> $professors */
            $professors = $this->collectionProvider->provide($operation, $uriVariables, $context);
            $this->flag([...$professors]);

            return $professors;
        }

        $professor = $this->itemProvider->provide($operation, $uriVariables, $context);
        if (!$professor instanceof Professor) {
            return null;
        }

        $this->flag([$professor]);

        return $professor;
    }

    /**
     * @param array<Professor> $professors
     */
    private function flag(array $professors): void
    {
        $ids = array_map(static fn (Professor $p): string => (string) $p->getId(), array_values($professors));
        $reported = array_flip($this->reportFlag->reportedIds('professor', $ids));

        foreach ($professors as $professor) {
            $professor->setReported(isset($reported[(string) $professor->getId()]));
        }
    }
}
