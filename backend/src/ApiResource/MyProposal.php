<?php

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use App\State\MyProposalsProvider;

/**
 * GET /me/proposals: lo que ha propuesto quien pregunta y sigue pendiente. Lo ya
 * decidido se comunica por correo y no se guarda aquí.
 */
#[ApiResource(
    operations: [
        new GetCollection(
            uriTemplate: '/me/proposals',
            paginationEnabled: false,
            provider: MyProposalsProvider::class,
            security: "is_granted('ROLE_USER')",
        ),
    ],
)]
final class MyProposal
{
    public function __construct(
        /** professor, degree, subject o professor_subject. */
        public readonly string $type,
        public readonly string $id,
        public readonly string $name,
        /** De qué cuelga: universidad, grado… */
        public readonly string $context,
    ) {
    }
}
