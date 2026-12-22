<?php

namespace App\Service;

use App\Entity\SuppressedName;
use App\Entity\University;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Impide volver a proponer a un docente suprimido (art. 17 RGPD) sin conservar
 * su nombre: solo se guarda un HMAC de nombre + universidad. Cambiar APP_SECRET
 * deja sin efecto los bloqueos anteriores.
 */
final class SuppressedNames
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        #[Autowire(env: 'APP_SECRET')]
        private readonly string $appSecret,
    ) {
    }

    /**
     * Sin universidad conocida (una ficha sin asignaturas) el bloqueo vale para
     * todas: es preferible a que la supresión no impida nada.
     *
     * @param list<University> $universities
     */
    public function block(string $name, array $universities): void
    {
        foreach ([] === $universities ? [null] : $universities as $university) {
            $fingerprint = $this->fingerprint($name, $university);
            if (!$this->exists([$fingerprint])) {
                $this->entityManager->persist(new SuppressedName($fingerprint));
            }
        }
    }

    public function isBlocked(string $name, ?University $university): bool
    {
        $fingerprints = [$this->fingerprint($name, null)];
        if (null !== $university) {
            $fingerprints[] = $this->fingerprint($name, $university);
        }

        return $this->exists($fingerprints);
    }

    /**
     * Sin acentos, mayúsculas, signos ni orden: "Pérez-García, Ana" y "ana garcia
     * perez" son el mismo nombre.
     */
    public static function normalize(string $name): string
    {
        $words = self::words($name);
        sort($words);

        return implode(' ', $words);
    }

    /** ¿Aparece el nombre completo, en ese orden, dentro del texto? */
    public static function mentions(?string $text, string $name): bool
    {
        $words = self::words($name);

        return null !== $text && [] !== $words
            && str_contains(' '.implode(' ', self::words($text)).' ', ' '.implode(' ', $words).' ');
    }

    /**
     * @return list<string>
     */
    private static function words(string $text): array
    {
        $plain = \Normalizer::normalize($text, \Normalizer::FORM_KD) ?: $text;
        $plain = (string) preg_replace('/\p{M}+/u', '', mb_strtolower($plain));

        return preg_split('/[^\p{L}\p{N}]+/u', $plain, -1, \PREG_SPLIT_NO_EMPTY) ?: [];
    }

    private function fingerprint(string $name, ?University $university): string
    {
        return hash_hmac('sha256', self::normalize($name).'|'.($university?->getId() ?? '*'), $this->appSecret);
    }

    /**
     * @param list<string> $fingerprints
     */
    private function exists(array $fingerprints): bool
    {
        return null !== $this->entityManager->getRepository(SuppressedName::class)->findOneBy(['fingerprint' => $fingerprints]);
    }
}
