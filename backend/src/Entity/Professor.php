<?php

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\SearchFilter;
use ApiPlatform\Metadata\ApiFilter;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use App\ApiResource\ProfessorModerationInput;
use App\ApiResource\ProfessorSearchResult;
use App\Enum\ProfessorStatus;
use App\Repository\ProfessorRepository;
use App\State\ProfessorModerationProcessor;
use App\State\ProfessorProcessor;
use App\State\ProfessorProvider;
use App\State\ProfessorSearchProvider;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

// Creada en Sprint 2 (I2.2). Agregados incrementales (sum_score_global,
// review_count, global_rating_cache): los mutadores addReviewScore/
// removeReviewScore/applyReviewScoreDelta (Sprint 3, I3.2/I3.3) los llaman
// directamente los write processors de Review (no un listener Doctrine con
// scheduleExtraUpdate) para que el ajuste viaje en el mismo flush() que la
// propia Review y comparta su transacción.
//
// Sprint 4: I4.1 añade el Assert\Regex anti-inyección + normalización NFC de
// fullName (ver setFullName), I4.4 añade el endpoint de moderación
// (/professors/{id}/moderate) y restringe el LISTADO público (GetCollection,
// ver ProfessorVisibilityExtension) a status=Published para anónimo/
// ROLE_USER — ROLE_ADMIN sigue viendo todos los estados (cola de
// moderación). El item se filtra igual: quien lo propuso sí lo resuelve
// mientras está Pending, para poder enlazarle asignaturas y reseñas; oculto,
// rechazado o suprimido es el mismo 404 para todos salvo los admins.
//
// Post abierto a ROLE_USER (es contenido generado por usuarios, nace en
// 'pending'); Put/Delete solo ROLE_ADMIN (decisión confirmada: la edición
// de un Professor es siempre una acción de moderación, no del autor).
// status/sumScoreGlobal/reviewCount/globalRatingCache/isClaimed son
// readable pero NUNCA writable vía API: sin esto, un ROLE_USER podría
// enviar "status": "published" en el POST y saltarse la moderación de
// Sprint 4, o falsear los agregados que solo debe tocar el subscriber.
#[ORM\Entity(repositoryClass: ProfessorRepository::class)]
#[ORM\Table(name: 'professor')]
#[ApiFilter(SearchFilter::class, properties: ['professorSubjects.subject.degree.university' => 'exact'])]
#[ApiResource(
    operations: [
        // Declarada antes que Get() a propósito: la ruta literal
        // /professors/search debe registrarse antes que /professors/{id}
        // (sin requirements en {id}), o el router le asigna "search" como
        // id y MainController revienta con "Invalid uri variables" en vez
        // de despachar a ProfessorSearchProvider.
        new GetCollection(
            uriTemplate: '/professors/search',
            paginationEnabled: false,
            provider: ProfessorSearchProvider::class,
            output: ProfessorSearchResult::class,
        ),
        new GetCollection(order: ['fullName' => 'ASC', 'id' => 'ASC'], provider: ProfessorProvider::class),
        new Get(provider: ProfessorProvider::class),
        new Post(security: "is_granted('ROLE_USER')", processor: ProfessorProcessor::class),
        // Processor propio: el de por defecto rellena lo que no llega con los
        // valores iniciales, y corregir el nombre de un docente pendiente lo
        // publicaba.
        new Put(security: "is_granted('ROLE_ADMIN')", processor: ProfessorProcessor::class),
        new Delete(security: "is_granted('ROLE_ADMIN')"),
        new Post(
            uriTemplate: '/professors/{id}/moderate',
            status: 200,
            security: "is_granted('ROLE_ADMIN')",
            input: ProfessorModerationInput::class,
            processor: ProfessorModerationProcessor::class,
        ),
    ],
)]
class Professor
{
    #[ORM\Id, ORM\Column(type: 'uuid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'NONE')]
    private Uuid $id;

    // Solo letras Unicode (con marcas combinantes para acentos), espacios,
    // puntos, guiones y apóstrofes (Sprint 4, I4.1): rechaza HTML/script y
    // caracteres de control sin bloquear nombres reales (p. ej. "María José
    // Pérez-García", "O'Connor", "J. Smith").
    #[ORM\Column(name: 'full_name', length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    #[Assert\Regex(pattern: "/^[\p{L}\p{M}.'\-\s]+$/u")]
    private string $fullName = '';

    #[ORM\Column(length: 20, enumType: ProfessorStatus::class)]
    #[ApiProperty(writable: false)]
    private ProfessorStatus $status = ProfessorStatus::Published;

    // true cuando el profesor fue creado por un ROLE_USER y aún no ha sido
    // revisado por un admin. El profesor ya es público (status=Published)
    // pero aparece en la cola de moderación hasta que el admin lo confirme
    // o rechace.
    #[ORM\Column(name: 'needs_review', options: ['default' => false])]
    #[ApiProperty(writable: false)]
    private bool $needsReview = false;

    #[ORM\Column(name: 'sum_score_global')]
    #[ApiProperty(writable: false)]
    private int $sumScoreGlobal = 0;

    #[ORM\Column(name: 'review_count')]
    #[ApiProperty(writable: false)]
    private int $reviewCount = 0;

    #[ORM\Column(name: 'global_rating_cache')]
    #[ApiProperty(writable: false)]
    private float $globalRatingCache = 0.0;

    #[ORM\Column(name: 'is_claimed')]
    #[ApiProperty(writable: false)]
    private bool $isClaimed = false;

    // Quien lo propuso: hasta que se apruebe, solo lo ven él y los admins.
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'created_by_id', nullable: true, onDelete: 'NO ACTION')]
    #[ApiProperty(writable: false, security: "is_granted('ROLE_ADMIN') or (user and object?.getCreatedBy() === user)")]
    private ?User $createdBy = null;

    // Sin columna: aviso público de denuncia pendiente (ReportFlag), que rellena
    // ProfessorProvider. null (y por tanto ausente) en las respuestas de escritura.
    #[ApiProperty(writable: false)]
    private ?bool $reported = null;

    /**
     * Relación inversa usada únicamente por el ApiFilter de universidad — no se serializa.
     *
     * @var Collection<int, ProfessorSubject>
     */
    #[ORM\OneToMany(mappedBy: 'professor', targetEntity: ProfessorSubject::class)]
    #[ApiProperty(readable: false, writable: false)]
    private Collection $professorSubjects;

    public function __construct()
    {
        $this->id = Uuid::v7();
        $this->professorSubjects = new ArrayCollection();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getFullName(): string
    {
        return $this->fullName;
    }

    /**
     * Normaliza a NFC (forma compuesta) antes de guardar (Sprint 4, I4.1):
     * sin esto, dos formas Unicode del mismo nombre (compuesta vs. con marca
     * combinante separada) se guardan como bytes distintos y pg_trgm las
     * trata como cadenas diferentes, rompiendo silenciosamente la búsqueda
     * de duplicados de I4.3 para el caso exacto que debería atrapar.
     */
    public function setFullName(string $fullName): static
    {
        $this->fullName = \Normalizer::normalize($fullName, \Normalizer::FORM_C) ?: $fullName;

        return $this;
    }

    public function getStatus(): ProfessorStatus
    {
        return $this->status;
    }

    public function setStatus(ProfessorStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getSumScoreGlobal(): int
    {
        return $this->sumScoreGlobal;
    }

    public function setSumScoreGlobal(int $sumScoreGlobal): static
    {
        $this->sumScoreGlobal = $sumScoreGlobal;

        return $this;
    }

    public function getReviewCount(): int
    {
        return $this->reviewCount;
    }

    public function setReviewCount(int $reviewCount): static
    {
        $this->reviewCount = $reviewCount;

        return $this;
    }

    public function getGlobalRatingCache(): float
    {
        return $this->globalRatingCache;
    }

    public function setGlobalRatingCache(float $globalRatingCache): static
    {
        $this->globalRatingCache = $globalRatingCache;

        return $this;
    }

    /** @return Collection<int, ProfessorSubject> */
    public function getProfessorSubjects(): Collection
    {
        return $this->professorSubjects;
    }

    public function isClaimed(): bool
    {
        return $this->isClaimed;
    }

    public function setClaimed(bool $isClaimed): static
    {
        $this->isClaimed = $isClaimed;

        return $this;
    }

    public function isNeedsReview(): bool
    {
        return $this->needsReview;
    }

    public function setNeedsReview(bool $needsReview): static
    {
        $this->needsReview = $needsReview;

        return $this;
    }

    public function getCreatedBy(): ?User
    {
        return $this->createdBy;
    }

    public function setCreatedBy(?User $createdBy): static
    {
        $this->createdBy = $createdBy;

        return $this;
    }

    public function getReported(): ?bool
    {
        return $this->reported;
    }

    public function setReported(bool $reported): static
    {
        $this->reported = $reported;

        return $this;
    }

    /**
     * Registra una reseña nueva en el agregado (Sprint 3, I3.2/I3.3): suma su
     * score y cuenta, luego recalcula la media cacheada. O(1), nunca un AVG()
     * sobre todas las reseñas — ver razonamiento en el plan de Sprint 3.
     */
    public function addReviewScore(int $score): static
    {
        $this->sumScoreGlobal += $score;
        ++$this->reviewCount;

        return $this->recomputeRatingCache();
    }

    /**
     * Quita una reseña del agregado (soft-delete de Review). Simétrico a
     * addReviewScore: resta score y cuenta, recalcula la media.
     */
    public function removeReviewScore(int $score): static
    {
        $this->sumScoreGlobal -= $score;
        --$this->reviewCount;

        return $this->recomputeRatingCache();
    }

    /**
     * Ajusta el agregado cuando una reseña existente cambia de score (edición
     * vía PUT, o upsert tras expirar el cooldown de 30 días): solo la suma se
     * mueve, el recuento no cambia.
     */
    public function applyReviewScoreDelta(int $delta): static
    {
        $this->sumScoreGlobal += $delta;

        return $this->recomputeRatingCache();
    }

    /**
     * Fija el agregado a un valor calculado desde cero. Solo para el comando
     * de reconciliación (app:professors:recalculate-aggregates): el camino
     * normal es siempre incremental, y usar esto en una petición HTTP sería
     * recorrer todas las reseñas del profesor por cada escritura.
     */
    public function resetAggregate(int $sumScoreGlobal, int $reviewCount): static
    {
        $this->sumScoreGlobal = $sumScoreGlobal;
        $this->reviewCount = $reviewCount;

        return $this->recomputeRatingCache();
    }

    private function recomputeRatingCache(): static
    {
        $this->globalRatingCache = $this->reviewCount > 0
            ? $this->sumScoreGlobal / $this->reviewCount
            : 0.0;

        return $this;
    }
}
