<?php

namespace App\DataFixtures;

use App\Entity\Degree;
use App\Entity\Professor;
use App\Entity\ProfessorSubject;
use App\Entity\Subject;
use App\Entity\University;
use App\Entity\User;
use App\Enum\ProfessorStatus;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Datos mínimos para desarrollo local (Sprint 6): sin esto, no había
 * ninguna universidad con email_domain registrado (el registro de
 * cualquier usuario fallaba con 422), ni ningún usuario ROLE_ADMIN para
 * probar el panel de administración. Solo para entornos dev/test, nunca
 * pensado para producción (las contraseñas son deliberadamente triviales).
 */
final class AppFixtures extends Fixture
{
    public function __construct(private readonly UserPasswordHasherInterface $passwordHasher)
    {
    }

    public function load(ObjectManager $manager): void
    {
        $university = new University();
        $university->setName('Universidad de Pruebas')
            ->setAcronym('UDP')
            ->setEmailDomain('udp.test');
        $manager->persist($university);

        $universities = [
            ['Universidad Complutense de Madrid',  'UCM',  'ucm.es'],
            ['Universidad Autónoma de Madrid',     'UAM',  'estudiante.uam.es'],
            ['Universidad Politécnica de Madrid',  'UPM',  'alumnos.upm.es'],
            ['Universidad de Barcelona',           'UB',   'alumnes.ub.edu'],
            ['Universitat Politècnica de Catalunya','UPC', 'upc.edu'],
            ['Universidad de Sevilla',             'US',   'alum.us.es'],
            ['Universidad de Valencia',            'UV',   'uv.es'],
            ['Universidad de Granada',             'UGR',  'correo.ugr.es'],
            ['Universidad de Salamanca',           'USAL', 'usal.es'],
            ['Universidad de Zaragoza',            'UNIZAR','unizar.es'],
            ['Universidad del País Vasco',         'UPV',  'ikasle.ehu.eus'],
            ['Universidad de Murcia',              'UM',   'um.es'],
            ['Universidad de Málaga',              'UMA',  'uma.es'],
            ['Universidad de Alicante',            'UA',   'alu.ua.es'],
            ['Universidad Carlos III de Madrid',   'UC3M', 'alumnos.uc3m.es'],
            ['Universidad Europea Miguel de Cervantes', 'UEMC', 'alumnos.uemc.es'],
        ];
        foreach ($universities as [$name, $acronym, $domain]) {
            $u = new University();
            $u->setName($name)->setAcronym($acronym)->setEmailDomain($domain);
            $manager->persist($u);
        }

        $admin = new User();
        $admin->setEmail('admin@udp.test')
            ->setUsername('admin')
            ->setPassword($this->passwordHasher->hashPassword($admin, 'admin1234'))
            ->setVerified(true)
            ->setRoles(['ROLE_USER', 'ROLE_ADMIN']);
        $manager->persist($admin);

        $student = new User();
        $student->setEmail('estudiante@udp.test')
            ->setUsername('estudiante1')
            ->setPassword($this->passwordHasher->hashPassword($student, 'estudiante1234'))
            ->setVerified(true);
        $manager->persist($student);

        $degree = new Degree();
        $degree->setName('Grado en Informática')->setUniversity($university);
        $manager->persist($degree);

        $subject = new Subject();
        $subject->setName('Estructuras de Datos')->setYear(2)->setDegree($degree);
        $manager->persist($subject);

        $professor = new Professor();
        $professor->setFullName('María José Pérez-García')->setStatus(ProfessorStatus::Published);
        $manager->persist($professor);

        $professorSubject = new ProfessorSubject();
        $professorSubject->setProfessor($professor)->setSubject($subject);
        $manager->persist($professorSubject);

        $manager->flush();
    }
}
