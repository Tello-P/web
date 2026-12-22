<?php

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\SearchFilter;
use ApiPlatform\Metadata\ApiFilter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use App\Repository\ProfessorSubjectRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

// Creada en Sprint 2 (I2.3). Pivote real profesor-asignatura: la futura
// Review (Sprint 3, I3.1) referenciará esta entidad, no FKs sueltas a
// Professor/Subject por separado. El constraint único [professor, subject]
// es la barrera dura contra duplicados; el 409 al violarlo lo traduce el
// exception_to_status global (config/packages/api_platform.yaml), no un
// State Processor propio — no hay processors de escritura en el proyecto
// todavía y esta asociación no necesita más lógica que un POST simple.
//
// ApiFilter (Sprint 6, I6.1): GET /professor_subjects?professor=<id>, para
// que la ficha de profesor del frontend resuelva qué asignaturas puede
// reseñar sin traer la colección completa. Entidad estándar sin provider
// propio, así que el SearchFilter de Doctrine ya cubre esto sin código
// adicional.
#[ORM\Entity(repositoryClass: ProfessorSubjectRepository::class)]
#[ORM\Table(name: 'professor_subject')]
#[ORM\UniqueConstraint(name: 'uniq_professor_subject', columns: ['professor_id', 'subject_id'])]
#[ApiFilter(SearchFilter::class, properties: ['professor' => 'exact', 'subject' => 'exact'])]
#[ApiResource(
    operations: [
        new GetCollection(order: ['id' => 'ASC']),
        new Get(),
        new Post(security: "is_granted('ROLE_USER')"),
    ],
)]
class ProfessorSubject
{
    #[ORM\Id, ORM\Column(type: 'uuid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'NONE')]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Professor::class, inversedBy: 'professorSubjects')]
    // NO ACTION en vez de RESTRICT: ver comentario en Degree::$university
    // sobre por qué RESTRICT produce un SQLSTATE que Doctrine no traduce.
    #[ORM\JoinColumn(nullable: false, onDelete: 'NO ACTION')]
    private Professor $professor;

    #[ORM\ManyToOne(targetEntity: Subject::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'NO ACTION')]
    private Subject $subject;

    public function __construct()
    {
        $this->id = Uuid::v7();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getProfessor(): Professor
    {
        return $this->professor;
    }

    public function setProfessor(Professor $professor): static
    {
        $this->professor = $professor;

        return $this;
    }

    public function getSubject(): Subject
    {
        return $this->subject;
    }

    public function setSubject(Subject $subject): static
    {
        $this->subject = $subject;

        return $this;
    }
}
