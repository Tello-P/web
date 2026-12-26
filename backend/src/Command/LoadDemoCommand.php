<?php

namespace App\Command;

use App\Entity\Degree;
use App\Entity\Professor;
use App\Entity\ProfessorSubject;
use App\Entity\Report;
use App\Entity\Review;
use App\Entity\ReviewTag;
use App\Entity\Subject;
use App\Entity\University;
use App\Entity\User;
use App\Enum\Attendance;
use App\Enum\ProfessorStatus;
use App\Enum\ReportReason;
use App\Service\AcademicYear;
use App\Service\ReviewAggregate;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Llena la web de datos inventados para probarla a mano: fichas con muchas, pocas
 * y ninguna reseña, una réplica, una denuncia, una propuesta y un catálogo con
 * docentes de varias asignaturas y asignaturas de varios docentes. Aparte de
 * AppFixtures para no cambiar los datos de los que dependen los E2E.
 */
#[AsCommand(name: 'app:demo:load', description: 'Añade datos inventados para probar la web a mano (solo dev).')]
final class LoadDemoCommand extends Command
{
    /**
     * Catálogo amplio: docentes con varias asignaturas y asignaturas con varios
     * docentes. Cada docente lleva cuántas reseñas tiene y en torno a qué nota.
     */
    private const CATALOG = [
        'Grado en Informática' => [
            ['Estructuras de Datos', 2, ['María José Pérez-García' => [14, 8], 'Tomás Urrutia Beltrán' => [22, 6], 'Nerea Castaño Vidal' => [4, 7]]],
            ['Programación I', 1, ['Tomás Urrutia Beltrán' => [35, 7], 'Nerea Castaño Vidal' => [18, 8], 'Gonzalo Prieto Lara' => [7, 4]]],
            ['Programación II', 1, ['Tomás Urrutia Beltrán' => [11, 6], 'María José Pérez-García' => [6, 9]]],
            ['Bases de Datos', 2, ['Nerea Castaño Vidal' => [26, 8], 'Hugo Salcedo Rey' => [9, 6]]],
            ['Sistemas Operativos', 2, ['Gonzalo Prieto Lara' => [16, 5], 'Hugo Salcedo Rey' => [2, 7]]],
            ['Redes de Computadores', 3, ['Hugo Salcedo Rey' => [13, 7]]],
            ['Ingeniería del Software', 3, ['Nerea Castaño Vidal' => [5, 9], 'Elena Bravo Montalbán' => [19, 6]]],
            ['Inteligencia Artificial', 4, ['Elena Bravo Montalbán' => [8, 8], 'Marcos Iriarte Soler' => [1, 6]]],
        ],
        'Grado en Matemáticas' => [
            ['Cálculo I', 1, ['Marcos Iriarte Soler' => [17, 7]]],
            ['Álgebra Lineal', 1, ['Marcos Iriarte Soler' => [28, 8], 'Lucía Ferrer Montes' => [10, 7], 'Paula Quiroga Ortiz' => [3, 5]]],
            ['Probabilidad', 2, ['Paula Quiroga Ortiz' => [20, 6], 'Andrés Solís Quintana' => [6, 5]]],
            ['Estadística', 2, ['Paula Quiroga Ortiz' => [12, 7]]],
            ['Topología', 3, ['Andrés Solís Quintana' => [0, 5]]],
        ],
        'Grado en Psicología' => [
            ['Psicología General', 1, ['Clara Montero Aguirre' => [31, 8], 'Rubén Oliva Cano' => [15, 5]]],
            ['Estadística para Psicología', 1, ['Paula Quiroga Ortiz' => [24, 4], 'Rubén Oliva Cano' => [5, 6]]],
            ['Psicología Social', 2, ['Clara Montero Aguirre' => [9, 9], 'Irene Balaguer Pons' => [2, 8]]],
            ['Neurociencia', 2, ['Irene Balaguer Pons' => [21, 7]]],
        ],
        'Grado en Derecho' => [
            ['Derecho Romano', 1, ['Víctor Llorente Sanz' => [27, 6], 'Amparo Gil de Biedma' => [12, 8]]],
            ['Derecho Civil I', 1, ['Amparo Gil de Biedma' => [33, 7], 'Víctor Llorente Sanz' => [8, 5], 'Sergio Navas Molina' => [4, 9]]],
            ['Derecho Penal', 2, ['Sergio Navas Molina' => [18, 8]]],
            ['Derecho Constitucional', 2, ['Víctor Llorente Sanz' => [6, 4], 'Sergio Navas Molina' => [0, 5]]],
        ],
    ];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ReviewAggregate $aggregate,
        #[Autowire('%kernel.environment%')]
        private readonly string $environment,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        // Reseñas falsas sobre fichas: nunca donde pueda haber datos reales.
        if (!\in_array($this->environment, ['dev', 'test'], true)) {
            $io->error('Los datos de demostración solo se cargan en dev.');

            return Command::FAILURE;
        }

        $university = $this->entityManager->getRepository(University::class)->findOneBy(['acronym' => 'UDP']);
        $student = $this->entityManager->getRepository(User::class)->findOneBy(['email' => 'estudiante@udp.test']);
        $admin = $this->entityManager->getRepository(User::class)->findOneBy(['email' => 'admin@udp.test']);
        if (null === $university || null === $student || null === $admin) {
            $io->error('Carga antes las fixtures: doctrine:fixtures:load.');

            return Command::FAILURE;
        }

        // Cada bloque se reconoce por sus cuentas, que nadie puede borrar desde la
        // web: así una base ya cargada recibe solo lo que se haya añadido después.
        $loaded = [];
        if (!$this->hasAuthor(1)) {
            $this->loadStates($university, $student, $admin);
            $this->entityManager->flush();
            $loaded[] = 'estados';
        }
        if (!$this->hasAuthor(41)) {
            $this->loadCatalog($university);
            $this->entityManager->flush();
            $loaded[] = 'catálogo';
        }

        if ([] === $loaded) {
            $io->note('Los datos de demostración ya están cargados.');
        } else {
            $io->success(sprintf('Datos de demostración cargados: %s.', implode(' y ', $loaded)));
        }

        return Command::SUCCESS;
    }

    private function hasAuthor(int $number): bool
    {
        return null !== $this->entityManager->getRepository(User::class)->findOneBy(['email' => sprintf('demo-%d@udp.test', $number)]);
    }

    /** Una ficha en cada estado: muchas, pocas y ninguna reseña, réplica, denuncia y propuesta. */
    private function loadStates(University $university, User $student, User $admin): void
    {
        // Siempre los mismos datos.
        mt_srand(2026);
        $authors = $this->authors($university, 1, 40);
        $tags = $this->entityManager->getRepository(ReviewTag::class)->findBy(['active' => true], ['name' => 'ASC']);

        $degree = (new Degree())->setName('Grado en Matemáticas')->setUniversity($university);
        $this->entityManager->persist($degree);
        $calculus = $this->subject($degree, 'Cálculo I', 1);
        $numerical = $this->subject($degree, 'Métodos numéricos', 2);
        $geometry = $this->subject($degree, 'Geometría diferencial', 3);

        $lucia = $this->professor('Lucía Ferrer Montes');
        $andres = $this->professor('Andrés Solís Quintana');
        $first = $this->review($this->link($lucia, $calculus), $authors, 40, 7, $tags);
        $this->review($this->link($lucia, $numerical), $authors, 12, 8, $tags);
        $this->review($this->link($lucia, $geometry), $authors, 3, 6, $tags);
        $this->review($this->link($andres, $calculus), $authors, 9, 5, $tags);
        $this->link($andres, $geometry);

        $first->publishReply("Gracias por dedicar un rato a escribir.\n\nDesde este curso he quitado dos entregas del segundo cuatrimestre.", $admin);

        $this->entityManager->persist((new Report())->setProfessor($andres)->setReason(ReportReason::Other)->setReasonOtherText('El segundo apellido es Quintanilla, no Quintana.'));

        $proposed = $this->professor('Inés Robledo Marín')->setStatus(ProfessorStatus::Pending)->setNeedsReview(true)->setCreatedBy($student);
        $this->entityManager->persist($proposed);
    }

    private function loadCatalog(University $university): void
    {
        mt_srand(2027);
        $authors = $this->authors($university, 41, 40);
        $tags = $this->entityManager->getRepository(ReviewTag::class)->findBy(['active' => true], ['name' => 'ASC']);
        $professors = [];

        foreach (self::CATALOG as $degreeName => $subjects) {
            $degree = $this->entityManager->getRepository(Degree::class)->findOneBy(['name' => $degreeName, 'university' => $university]);
            if (null === $degree) {
                $degree = (new Degree())->setName($degreeName)->setUniversity($university);
                $this->entityManager->persist($degree);
            }
            foreach ($subjects as [$subjectName, $year, $teachers]) {
                $subject = $this->entityManager->getRepository(Subject::class)->findOneBy(['name' => $subjectName, 'degree' => $degree])
                    ?? $this->subject($degree, $subjectName, $year);
                foreach ($teachers as $name => [$count, $around]) {
                    $professor = $professors[$name] ??= $this->entityManager->getRepository(Professor::class)->findOneBy(['fullName' => $name])
                        ?? $this->professor($name);
                    $link = $this->entityManager->getRepository(ProfessorSubject::class)->findOneBy(['professor' => $professor, 'subject' => $subject])
                        ?? $this->link($professor, $subject);
                    $this->review($link, $authors, $count, $around, $tags);
                }
            }
        }
    }

    /**
     * @return list<User>
     */
    private function authors(University $university, int $from, int $count): array
    {
        $authors = [];
        for ($i = $from; $i < $from + $count; ++$i) {
            // Sin contraseña válida: solo firman reseñas, nadie entra con ellas.
            $authors[] = $author = (new User())->setEmail(sprintf('demo-%d@udp.test', $i))->setPassword('!')->setVerified(true)->setUniversity($university);
            $this->entityManager->persist($author);
        }

        return $authors;
    }

    private function subject(Degree $degree, string $name, int $year): Subject
    {
        $subject = (new Subject())->setName($name)->setYear($year)->setDegree($degree);
        $this->entityManager->persist($subject);

        return $subject;
    }

    private function professor(string $name): Professor
    {
        $professor = (new Professor())->setFullName($name)->setStatus(ProfessorStatus::Published);
        $this->entityManager->persist($professor);

        return $professor;
    }

    private function link(Professor $professor, Subject $subject): ProfessorSubject
    {
        $link = (new ProfessorSubject())->setProfessor($professor)->setSubject($subject);
        $this->entityManager->persist($link);

        return $link;
    }

    /**
     * @param list<User>      $authors
     * @param list<ReviewTag> $tags
     */
    private function review(ProfessorSubject $link, array $authors, int $count, int $around, array $tags): ProfessorSubject
    {
        for ($i = 0; $i < $count; ++$i) {
            $isTest = self::answer();
            $review = (new Review())
                ->setUser($authors[$i])
                ->setProfessorSubject($link)
                ->setScoreGlobal(self::score($around))
                ->setScoreDifficulty(self::score(7))
                ->setScoreWorkload(self::score(6))
                ->setAcademicYear(AcademicYear::current() - mt_rand(0, 2))
                ->setAttendance([null, ...Attendance::cases()][mt_rand(0, \count(Attendance::cases()))])
                ->setExamIsTest($isTest)
                ->setWrongAnswerPenalty(true === $isTest ? self::answer() : null)
                ->setHasPartialExams(self::answer())
                ->setAllowsMaterialInExam(self::answer())
                ->setSharesSampleExams(self::answer())
                ->setExamMatchesClass(self::answer())
                ->setExplainsWell(self::answer())
                ->setAccessible(self::answer())
                ->setGradesQuickly(self::answer())
                ->setHasRecordedClassesOrOnlineMaterial(self::answer());
            if ([] !== $tags) {
                $review->setTags([$tags[mt_rand(0, \count($tags) - 1)]]);
            }
            // Repartidas en el tiempo, o saltaría el aviso de pico de reseñas.
            (new \ReflectionProperty(Review::class, 'createdAt'))->setValue($review, new \DateTimeImmutable(sprintf('-%d days', 3 + $i * 5)));
            $this->entityManager->persist($review);
            $this->aggregate->addIfCounts($review);
        }

        return $link;
    }

    private static function score(int $around): int
    {
        return max(1, min(10, $around + mt_rand(-1, 1) + mt_rand(-1, 1)));
    }

    /** Una de cada cuatro se queda sin contestar. */
    private static function answer(): ?bool
    {
        return [null, true, true, false][mt_rand(0, 3)];
    }
}
