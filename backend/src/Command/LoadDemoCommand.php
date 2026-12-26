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
 * y ninguna reseña, una réplica, una denuncia y una propuesta. Aparte de
 * AppFixtures para no cambiar los datos de los que dependen los E2E.
 */
#[AsCommand(name: 'app:demo:load', description: 'Añade datos inventados para probar la web a mano (solo dev).')]
final class LoadDemoCommand extends Command
{
    private const MARKER = 'Lucía Ferrer Montes';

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
        if (null !== $this->entityManager->getRepository(Professor::class)->findOneBy(['fullName' => self::MARKER])) {
            $io->note('Los datos de demostración ya están cargados.');

            return Command::SUCCESS;
        }

        // Siempre los mismos datos.
        mt_srand(2026);
        $authors = $this->authors($university, 40);
        $tags = $this->entityManager->getRepository(ReviewTag::class)->findBy(['active' => true], ['name' => 'ASC']);

        $degree = (new Degree())->setName('Grado en Matemáticas')->setUniversity($university);
        $this->entityManager->persist($degree);
        $calculus = $this->subject($degree, 'Cálculo I', 1);
        $numerical = $this->subject($degree, 'Métodos numéricos', 2);
        $geometry = $this->subject($degree, 'Geometría diferencial', 3);

        $lucia = $this->professor(self::MARKER);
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

        $this->entityManager->flush();
        $io->success('Datos de demostración cargados.');

        return Command::SUCCESS;
    }

    /**
     * @return list<User>
     */
    private function authors(University $university, int $count): array
    {
        $authors = [];
        for ($i = 1; $i <= $count; ++$i) {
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
