<?php

namespace App\DataFixtures;

use App\Entity\Degree;
use App\Entity\Professor;
use App\Entity\ProfessorSubject;
use App\Entity\ReviewTag;
use App\Entity\Subject;
use App\Entity\University;
use App\Entity\UniversityDomain;
use App\Entity\User;
use App\Enum\ProfessorStatus;
use App\Enum\UniversityDomainKind;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Datos mínimos para desarrollo local (Sprint 6): sin esto, no había
 * ninguna universidad con un dominio de correo registrado (el registro de
 * cualquier usuario fallaba con 422), ni ningún usuario ROLE_ADMIN para
 * probar el panel de administración. Solo para entornos dev/test, nunca
 * pensado para producción (las contraseñas son deliberadamente triviales).
 */
final class AppFixtures extends Fixture
{
    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
        #[Autowire('%kernel.environment%')]
        private readonly string $environment,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        // Guarda dura, no solo el aviso del docblock: estas fixtures crean un
        // ROLE_ADMIN con contraseña conocida. Un `doctrine:fixtures:load`
        // ejecutado por error contra producción (o contra una base de datos
        // real desde una máquina mal configurada) sería una cuenta de
        // administrador regalada.
        if (!\in_array($this->environment, ['dev', 'test'], true)) {
            throw new \LogicException(sprintf('AppFixtures solo puede cargarse en dev o test, no en "%s".', $this->environment));
        }

        // Universidad de pruebas (admin/student usan @udp.test)
        $udp = new University();
        $udp->setName('Universidad de Pruebas')->setAcronym('UDP');
        $manager->persist($udp);
        $this->addDomain($manager, $udp, 'udp.test');
        $this->addDomain($manager, $udp, 'alumni.udp.test', UniversityDomainKind::Alumni);
        $this->addDomain($manager, $udp, 'docentes.udp.test', UniversityDomainKind::Staff);

        // UEMC — referencia guardada para crear sus grados y asignaturas
        $uemc = new University();
        $uemc->setName('Universidad Europea Miguel de Cervantes')->setAcronym('UEMC');
        $manager->persist($uemc);
        $this->addDomain($manager, $uemc, 'alumnos.uemc.es');

        foreach ([
            ['Universidad Complutense de Madrid',   'UCM',    'ucm.es'],
            ['Universidad Autónoma de Madrid',      'UAM',    'estudiante.uam.es'],
            ['Universidad Politécnica de Madrid',   'UPM',    'alumnos.upm.es'],
            ['Universidad de Barcelona',            'UB',     'alumnes.ub.edu'],
            ['Universitat Politècnica de Catalunya', 'UPC',    'upc.edu'],
            ['Universidad de Sevilla',              'US',     'alum.us.es'],
            ['Universidad de Valencia',             'UV',     'uv.es'],
            ['Universidad de Granada',              'UGR',    'correo.ugr.es'],
            ['Universidad de Salamanca',            'USAL',   'usal.es'],
            ['Universidad de Zaragoza',             'UNIZAR', 'unizar.es'],
            ['Universidad del País Vasco',          'UPV',    'ikasle.ehu.eus'],
            ['Universidad de Murcia',               'UM',     'um.es'],
            ['Universidad de Málaga',               'UMA',    'uma.es'],
            ['Universidad de Alicante',             'UA',     'alu.ua.es'],
            ['Universidad Carlos III de Madrid',    'UC3M',   'alumnos.uc3m.es'],
        ] as [$name, $acronym, $domain]) {
            $u = new University();
            $u->setName($name)->setAcronym($acronym);
            $manager->persist($u);
            $this->addDomain($manager, $u, $domain);
        }

        // Etiquetas de reseña: describen la docencia, nunca a la persona, y no
        // repiten lo que ya preguntan los campos sí/no del formulario.
        foreach ([
            'Clases participativas',
            'Criterios de evaluación claros',
            'Ejemplos aplicados',
            'Enfoque práctico',
            'Enfoque teórico',
            'Evaluación continua',
            'Materiales completos',
            'Ritmo intenso',
            'Trabajo en grupo',
        ] as $tagName) {
            $tag = new ReviewTag();
            $tag->setName($tagName);
            $manager->persist($tag);
        }

        // Usuarios de prueba
        $admin = new User();
        $admin->setEmail('admin@udp.test')
            ->setUniversity($udp)
            ->setPassword($this->passwordHasher->hashPassword($admin, 'admin1234'))
            ->setVerified(true)
            ->setUniversity($udp)
            ->setRoles(['ROLE_USER', 'ROLE_ADMIN']);
        $manager->persist($admin);

        $student = new User();
        $student->setEmail('estudiante@udp.test')
            ->setUniversity($udp)
            ->setPassword($this->passwordHasher->hashPassword($student, 'estudiante1234'))
            ->setUniversity($udp)
            ->setVerified(true);
        $manager->persist($student);

        // Grado y asignatura de prueba en UDP
        $degreeUdp = new Degree();
        $degreeUdp->setName('Grado en Informática')->setUniversity($udp);
        $manager->persist($degreeUdp);

        $subjectUdp = new Subject();
        $subjectUdp->setName('Estructuras de Datos')->setYear(2)->setDegree($degreeUdp);
        $manager->persist($subjectUdp);

        $professor = new Professor();
        $professor->setFullName('María José Pérez-García')->setStatus(ProfessorStatus::Published);
        $manager->persist($professor);

        $professorSubject = new ProfessorSubject();
        $professorSubject->setProfessor($professor)->setSubject($subjectUdp);
        $manager->persist($professorSubject);

        // ── UEMC: Grado en Ingeniería Informática ────────────────────────────
        $gii = new Degree();
        $gii->setName('Grado en Ingeniería Informática')->setUniversity($uemc);
        $manager->persist($gii);

        foreach ([
            // [nombre, año]
            ['Fundamentos de Informática I',            1],
            ['Fundamentos Matemáticos I',               1],
            ['Economía de la Empresa',                  1],
            ['Fundamentos de Programación I',           1],
            ['Competencia Digital',                     1],
            ['Fundamentos de Informática II',           1],
            ['Fundamentos Matemáticos II',              1],
            ['Legislación Informática',                 1],
            ['Fundamentos Físicos',                     1],
            ['Fundamentos de Programación II',          1],
            ['Estructura de Computadores',              2],
            ['Estructuras de Datos',                    2],
            ['Ingeniería del Software I',               2],
            ['Sistemas Operativos',                     2],
            ['Matemática Discreta',                     2],
            ['Métodos y Técnicas de Programación Avanzada', 2],
            ['Ampliación de Sistemas Operativos',       2],
            ['Ingeniería del Software II',              2],
            ['Estadística',                             2],
            ['Professional English (Inglés Profesional)', 2],
            ['Bases de Datos I',                        3],
            ['Inteligencia Artificial',                 3],
            ['Redes de Comunicaciones',                 3],
            ['Desarrollo Web I',                        3],
            ['Ciclo de Vida Seguro de Software',        3],
            ['Introducción al Big Data',                3],
            ['Fundamentos de Seguridad Informática y Criptografía', 3],
            ['Desarrollo Web II',                       3],
            ['Bases de Datos II',                       3],
            ['Ampliación de Ingeniería del Software',   3],
            ['Sistemas Operativos Empresariales',       3],
            ['Prácticas Externas',                      4],
            ['Gestión de Proyectos',                    4],
            ['Ampliación de Inteligencia Artificial',   4],
            ['Ataques a Sistemas Informáticos',         4],
            ['Herramientas de Soporte al Aprendizaje Automático', 4],
            ['Innovación y Emprendimiento',             4],
            ['Comunicación Eficaz',                     4],
            ['Trabajo Fin de Grado (TFG)',              4],
            ['Defensa de Sistemas Informáticos',        4],
            ['Desarrollo de Aplicaciones de Aprendizaje Automático', 4],
            ['Sostenibilidad y Compromiso Social',      4],
        ] as [$name, $year]) {
            $s = new Subject();
            $s->setName($name)->setYear($year)->setDegree($gii);
            $manager->persist($s);
        }

        // ── UEMC: Grado en Ingeniería de Organización Industrial ─────────────
        $gioi = new Degree();
        $gioi->setName('Grado en Ingeniería de Organización Industrial')->setUniversity($uemc);
        $manager->persist($gioi);

        foreach ([
            ['Álgebra Lineal',                                          1],
            ['Cálculo',                                                 1],
            ['Física I',                                                1],
            ['Fundamentos de Química',                                  1],
            ['Expresión Gráfica y Cartografía',                         1],
            ['Ampliación de Cálculo',                                   1],
            ['Física II',                                               1],
            ['Fundamentos de Administración de Empresas',               1],
            ['Ciencia y Tecnología de los Materiales',                  1],
            ['Fundamentos de Informática',                              1],
            ['Estadística',                                             2],
            ['Fundamentos de Ingeniería Eléctrica',                     2],
            ['Mecánica de Fluidos',                                     2],
            ['Resistencia de Materiales',                               2],
            ['Expresión Oral y Escrita',                                2],
            ['Termodinámica Aplicada y Transmisión de Calor',           2],
            ['Tecnologías de Fabricación',                              2],
            ['Sistemas Electrónicos y Automatización',                  2],
            ['Organización y Gestión de Empresas',                      2],
            ['Inglés Técnico',                                          2],
            ['Métodos Cuantitativos de Organización',                   3],
            ['Gestión de la Calidad',                                   3],
            ['Dirección de Operaciones y Logística I',                  3],
            ['Estructuras y Construcciones Industriales',               3],
            ['Prevención de Riesgos Laborales',                         3],
            ['Dirección de Operaciones y Logística II',                 3],
            ['Ingeniería Ambiental y Sostenibilidad',                   3],
            ['Gestión de Proyectos',                                    3],
            ['Sistemas de Información para la Gestión (ERP)',           3],
            ['Mantenimiento Industrial',                                3],
            ['Dirección Estratégica',                                   4],
            ['Gestión de la Innovación y Tecnología',                   4],
            ['Viabilidad de Proyectos de Inversión',                    4],
            ['Asignaturas Optativas de Especialización',                4],
            ['Legislación Industrial',                                  4],
            ['Prácticas Externas Obligatorias',                         4],
            ['Trabajo Fin de Grado (TFG)',                              4],
        ] as [$name, $year]) {
            $s = new Subject();
            $s->setName($name)->setYear($year)->setDegree($gioi);
            $manager->persist($s);
        }

        // ── UEMC: Grado en Arquitectura Técnica ──────────────────────────────
        $gat = new Degree();
        $gat->setName('Grado en Arquitectura Técnica')->setUniversity($uemc);
        $manager->persist($gat);

        foreach ([
            ['Matemáticas Aplicadas a la Edificación I',                1],
            ['Fundamentos de Física en la Edificación',                 1],
            ['Geometría Descriptiva',                                   1],
            ['Introducción a la Construcción',                          1],
            ['Dibujo Arquitectónico I',                                 1],
            ['Matemáticas Aplicadas a la Edificación II',               1],
            ['Materiales de Construcción I',                            1],
            ['Dibujo Arquitectónico II',                                1],
            ['Derecho Aplicado a la Edificación',                       1],
            ['Expresión Oral y Escrita',                                1],
            ['Materiales de Construcción II',                           2],
            ['Sistemas Constructivos I',                                2],
            ['Mecánica de Estructuras I',                               2],
            ['Topografía y Replanteos',                                 2],
            ['Competencia Digital Aplicada',                            2],
            ['Materiales de Construcción III',                          2],
            ['Sistemas Constructivos II',                               2],
            ['Mecánica de Estructuras II',                              2],
            ['Instalaciones en la Edificación I',                       2],
            ['Inglés Técnico',                                          2],
            ['Estructuras de Hormigón y Acero',                         3],
            ['Instalaciones en la Edificación II',                      3],
            ['Equipos de Obra y Medios Auxiliares',                     3],
            ['Mediciones y Presupuestos',                               3],
            ['Prevención de Riesgos Laborales y Seguridad',             3],
            ['Patología y Rehabilitación de Edificios',                 3],
            ['Gestión del Proceso Edificatorio',                        3],
            ['Control de Calidad en la Edificación',                    3],
            ['Sostenibilidad y Eficiencia Energética',                  3],
            ['Programación y Planificación de Obras',                   3],
            ['Dirección Técnica de Obras',                              4],
            ['Peritaciones y Tasaciones Inmobiliarias',                 4],
            ['Proyecto Técnico de Edificación',                         4],
            ['Asignaturas Optativas',                                   4],
            ['Deontología y Práctica Profesional',                      4],
            ['Prácticas Externas Obligatorias',                         4],
            ['Trabajo Fin de Grado (TFG)',                              4],
        ] as [$name, $year]) {
            $s = new Subject();
            $s->setName($name)->setYear($year)->setDegree($gat);
            $manager->persist($s);
        }

        // ── UEMC: Grado en Tecnología e Innovación Alimentaria ───────────────
        $gtia = new Degree();
        $gtia->setName('Grado en Tecnología e Innovación Alimentaria')->setUniversity($uemc);
        $manager->persist($gtia);

        foreach ([
            ['Biología General y Celular',                              1],
            ['Química General',                                         1],
            ['Matemáticas Aplicadas',                                   1],
            ['Física Aplicada a Procesos Alimentarios',                 1],
            ['Expresión Oral y Escrita',                                1],
            ['Bioquímica de los Alimentos',                             1],
            ['Química Orgánica',                                        1],
            ['Estadística Aplicada',                                    1],
            ['Fundamentos de Gestión de la Empresa Alimentaria',        1],
            ['Introducción a la Industria Alimentaria',                 1],
            ['Microbiología Alimentaria',                               2],
            ['Análisis Químico e Instrumental de Alimentos',            2],
            ['Operaciones Unitarias en la Industria Alimentaria I',     2],
            ['Fisiología Humana y Nutrición',                           2],
            ['Inglés Profesional',                                      2],
            ['Operaciones Unitarias en la Industria Alimentaria II',    2],
            ['Parasitología y Toxicología Alimentaria',                 2],
            ['Análisis Sensorial de los Alimentos',                     2],
            ['Economía y Marketing Alimentario',                        2],
            ['Competencia Digital',                                     2],
            ['Tecnología de los Alimentos de Origen Animal',            3],
            ['Tecnología de los Alimentos de Origen Vegetal',           3],
            ['Biotecnología Alimentaria',                               3],
            ['Gestión de la Calidad y Seguridad Alimentaria (HACCP)',   3],
            ['Envases y Embalajes',                                     3],
            ['Formulación e Innovación de Nuevos Productos',            3],
            ['Diseño de Industrias Alimentarias',                       3],
            ['Trazabilidad y Legislación Alimentaria',                  3],
            ['Subproductos y Gestión Ambiental en la Industria',        3],
            ['Nutrición Avanzada y Dietética',                          3],
            ['Desarrollo y Emprendimiento en el Sector Alimentario',    4],
            ['Automatización y Control de Procesos',                    4],
            ['Gastronomía Científica',                                  4],
            ['Asignaturas Optativas',                                   4],
            ['Ética y Deontología Profesional',                         4],
            ['Prácticas Externas en Industrias del Sector',             4],
            ['Trabajo Fin de Grado (TFG)',                              4],
        ] as [$name, $year]) {
            $s = new Subject();
            $s->setName($name)->setYear($year)->setDegree($gtia);
            $manager->persist($s);
        }

        // ── UEMC: Grado en Ciencias Ambientales ──────────────────────────────
        $gca = new Degree();
        $gca->setName('Grado en Ciencias Ambientales')->setUniversity($uemc);
        $manager->persist($gca);

        foreach ([
            ['Biología Celular e Histología',                           1],
            ['Química General',                                         1],
            ['Matemáticas para las Ciencias Ambientales',               1],
            ['Geología General',                                        1],
            ['Expresión Oral y Escrita',                                1],
            ['Botánica y Zoología Aplicadas',                           1],
            ['Física de los Procesos Ambientales',                      1],
            ['Estadística Aplicada',                                    1],
            ['Geografía Física y Climatología',                         1],
            ['Introducción a las Ciencias Ambientales',                 1],
            ['Ecología General',                                        2],
            ['Química Ambiental',                                       2],
            ['Sistemas de Información Geográfica (SIG)',                2],
            ['Fundamentos de Derecho Ambiental',                        2],
            ['Competencia Digital',                                     2],
            ['Ecología de Comunidades y Ecosistemas',                   2],
            ['Edafología (Ciencia del Suelo)',                          2],
            ['Hidrología e Hidrogeología',                              2],
            ['Economía Ambiental y Ecológica',                          2],
            ['Inglés Técnico',                                          2],
            ['Gestión y Tratamiento de Residuos',                       3],
            ['Tecnologías para el Tratamiento de Aguas',                3],
            ['Contaminación Atmosférica y Acústica',                    3],
            ['Evaluación de Impacto Ambiental I',                       3],
            ['Conservación de la Biodiversidad',                        3],
            ['Evaluación de Impacto Ambiental II',                      3],
            ['Ordenación del Territorio y Urbanismo',                   3],
            ['Auditorías y Sistemas de Gestión Ambiental (ISO 14001)',  3],
            ['Energías Renovables y Eficiencia Energética',             3],
            ['Toxicología Ambiental y Salud Pública',                   3],
            ['Restauración Ecológica de Espacios Degradados',           4],
            ['Gestión y Planificación de Espacios Naturales Protegidos', 4],
            ['Cambio Climático y Políticas Ambientales',                4],
            ['Asignaturas Optativas',                                   4],
            ['Cooperación y Desarrollo Sostenible',                     4],
            ['Prácticas Externas',                                      4],
            ['Trabajo Fin de Grado (TFG)',                              4],
        ] as [$name, $year]) {
            $s = new Subject();
            $s->setName($name)->setYear($year)->setDegree($gca);
            $manager->persist($s);
        }

        // ── UEMC: Facultad de Ciencias de la Salud ───────────────────────────

        // Fisioterapia
        $fisio = new Degree();
        $fisio->setName('Grado en Fisioterapia')->setUniversity($uemc);
        $manager->persist($fisio);
        foreach ([
            ['Anatomía Humana I (Aparato Locomotor)',                                           1],
            ['Histología y Biología Celular',                                                   1],
            ['Fisiología Humana I',                                                             1],
            ['Física Aplicada a la Fisioterapia',                                               1],
            ['Expresión Oral y Escrita',                                                        1],
            ['Anatomía Humana II (Esplacnología y Neuroanatomía)',                              1],
            ['Fisiología Humana II',                                                            1],
            ['Psicología Aplicada a la Salud',                                                  1],
            ['Bioestadística y Fundamentos de Investigación',                                   1],
            ['Introducción a la Fisioterapia',                                                  1],
            ['Cinesiterapia (Ciencia del Movimiento)',                                          2],
            ['Valoración en Fisioterapia',                                                      2],
            ['Procedimientos Generales en Fisioterapia I (Electroterapia y Termoterapia)',      2],
            ['Patología Médico-Quirúrgica I',                                                   2],
            ['Bioética y Deontología',                                                          2],
            ['Procedimientos Generales en Fisioterapia II (Terapia Manual)',                    2],
            ['Patología Médico-Quirúrgica II',                                                  2],
            ['Fisioterapia en Especialidades Clínicas I',                                       2],
            ['Biomecánica Humana',                                                              2],
            ['Inglés Sanitario',                                                                2],
            ['Fisioterapia en Especialidades Clínicas II (Neurología y Cardio-respiratorio)',   3],
            ['Fisioterapia del Aparato Locomotor I',                                            3],
            ['Métodos Específicos de Intervención en Fisioterapia',                             3],
            ['Salud Pública y Gestión Sanitaria',                                               3],
            ['Estancias Clínicas I',                                                            3],
            ['Fisioterapia del Aparato Locomotor II',                                           3],
            ['Fisioterapia en Especialidades Clínicas III (Pediatría, Geriatría y Suelo Pélvico)', 3],
            ['Ergonomía y Salud Laboral',                                                       3],
            ['Estancias Clínicas II',                                                           3],
            ['Fisioterapia Deportiva',                                                          4],
            ['Diagnóstico por Imagen para Fisioterapeutas',                                     4],
            ['Estancias Clínicas III',                                                          4],
            ['Asignaturas Optativas de Especialización',                                        4],
            ['Estancias Clínicas IV',                                                           4],
            ['Trabajo Fin de Grado (TFG)',                                                      4],
        ] as [$name, $year]) {
            $s = new Subject();
            $s->setName($name)->setYear($year)->setDegree($fisio);
            $manager->persist($s);
        }

        // CAFD
        $cafd = new Degree();
        $cafd->setName('Grado en Ciencias de la Actividad Física y del Deporte')->setUniversity($uemc);
        $manager->persist($cafd);
        foreach ([
            ['Anatomía Funcional del Aparato Locomotor',                                1],
            ['Pedagogía y Fundamentos del Deporte',                                     1],
            ['Deportes Individuales I (Atletismo y Natación)',                          1],
            ['Historia y Sociología del Deporte',                                       1],
            ['Expresión Oral y Escrita',                                                1],
            ['Fisiología Humana',                                                       1],
            ['Psicología de la Actividad Física',                                       1],
            ['Deportes Individuales II (Gimnasia y Deportes de Raqueta)',               1],
            ['Manifestaciones Básicas de la Motricidad',                                1],
            ['Competencia Digital',                                                     1],
            ['Fisiología del Ejercicio I',                                              2],
            ['Biomecánica de la Actividad Física',                                      2],
            ['Deportes Colectivos I (Baloncesto y Balonmano)',                          2],
            ['Teoría e Instituciones de la Educación Física',                           2],
            ['Estadística Aplicada al Deporte',                                         2],
            ['Fisiología del Ejercicio II',                                             2],
            ['Aprendizaje y Desarrollo Motor',                                          2],
            ['Deportes Colectivos II (Fútbol y Voleibol)',                              2],
            ['Expresión Corporal y Danza',                                              2],
            ['Inglés Profesional',                                                      2],
            ['Teoría y Práctica del Entrenamiento Deportivo',                           3],
            ['Planificación del Entrenamiento',                                         3],
            ['Actividad Física y Salud en Poblaciones Especiales',                      3],
            ['Deportes de Naturaleza y Aventura',                                       3],
            ['Evaluación de la Condición Física',                                       3],
            ['Prescripción del Ejercicio Físico para la Salud',                         3],
            ['Organización y Gestión de Entidades Deportivas',                          3],
            ['Nuevas Tecnologías Aplicadas al Rendimiento Deportivo',                   3],
            ['Metodología de la Enseñanza Deportiva',                                   3],
            ['Sociología e Instalaciones Deportivas',                                   3],
            ['Nutrición y Ergogenia en el Deporte',                                     4],
            ['Readaptación Físico-Deportiva de Lesiones',                               4],
            ['Dirección de Equipos y Psicología del Alto Rendimiento',                  4],
            ['Optativas de Mención (Salud o Rendimiento)',                              4],
            ['Práctica Profesional y Deontología',                                      4],
            ['Prácticas Externas Obligatorias',                                         4],
            ['Trabajo Fin de Grado (TFG)',                                              4],
        ] as [$name, $year]) {
            $s = new Subject();
            $s->setName($name)->setYear($year)->setDegree($cafd);
            $manager->persist($s);
        }

        // Enfermería
        $enf = new Degree();
        $enf->setName('Grado en Enfermería')->setUniversity($uemc);
        $manager->persist($enf);
        foreach ([
            ['Anatomía Humana Funcional',                                               1],
            ['Fisiología Humana I',                                                     1],
            ['Bioquímica e Inmunología',                                                1],
            ['Fundamentos Teóricos y Metodológicos de la Enfermería',                  1],
            ['Expresión Oral y Escrita',                                                1],
            ['Fisiología Humana II',                                                    1],
            ['Psicología de la Salud y la Comunicación',                               1],
            ['Ciencias Psicosociales Aplicadas',                                        1],
            ['Bioestadística y Sistemas de Información',                                1],
            ['Nutrición y Dietética Básica',                                            1],
            ['Farmacología Aplicada',                                                   2],
            ['Enfermería Comunitaria I',                                                2],
            ['Enfermería Médico-Quirúrgica I',                                          2],
            ['Fisiopatología de los Cuidados',                                          2],
            ['Ética, Legislación y Deontología Profesional',                            2],
            ['Enfermería Médico-Quirúrgica II',                                         2],
            ['Cuidados Paliativos y Oncología',                                         2],
            ['Inglés Clínico',                                                          2],
            ['Prácticas Clínicas I',                                                    2],
            ['Cuidados Enfermeros en la Infancia y Adolescencia (Pediatría)',           3],
            ['Enfermería Maternal y Salud Reproductiva (Ginecología)',                  3],
            ['Enfermería de Salud Mental',                                              3],
            ['Enfermería Comunitaria II',                                               3],
            ['Enfermería Geriátrica y Cuidados al Paciente Crónico',                   3],
            ['Gestión de Servicios de Enfermería y Salud Pública',                     3],
            ['Prácticas Clínicas II',                                                   3],
            ['Prácticas Clínicas III',                                                  3],
            ['Enfermería de Urgencias, Emergencias y Cuidados Críticos',               4],
            ['Investigación en Enfermería y Evidencia Científica',                      4],
            ['Prácticas Clínicas IV',                                                   4],
            ['Asignaturas Optativas',                                                   4],
            ['Practicum Clínico Tutelado Final',                                        4],
            ['Trabajo Fin de Grado (TFG)',                                              4],
        ] as [$name, $year]) {
            $s = new Subject();
            $s->setName($name)->setYear($year)->setDegree($enf);
            $manager->persist($s);
        }

        // Psicología
        $psico = new Degree();
        $psico->setName('Grado en Psicología')->setUniversity($uemc);
        $manager->persist($psico);
        foreach ([
            ['Historia de la Psicología',                                               1],
            ['Psicología del Desarrollo I',                                             1],
            ['Fundamentos de Psicobiología',                                            1],
            ['Introducción a la Investigación en Psicología',                           1],
            ['Expresión Oral y Escrita',                                                1],
            ['Psicología de la Atención y Percepción',                                  1],
            ['Psicología del Aprendizaje',                                              1],
            ['Psicología del Desarrollo II',                                            1],
            ['Estadística Aplicada a la Psicología',                                    1],
            ['Epistemología de la Ciencia',                                             1],
            ['Psicología de la Memoria',                                                2],
            ['Psicología Social',                                                       2],
            ['Psicofisiología',                                                         2],
            ['Fundamentos de Psicometría y Test',                                       2],
            ['Evaluación Psicopedagógica',                                              2],
            ['Psicología de la Motivación y Emoción',                                   2],
            ['Psicología de los Grupos y de la Organización',                           2],
            ['Neurofisiología y Neuropsicología Básica',                                2],
            ['Métodos de Investigación Cualitativa y Cuantitativa',                     2],
            ['Inglés Profesional',                                                      2],
            ['Psicología del Pensamiento y Lenguaje',                                   3],
            ['Psicopatología General (Adultos)',                                         3],
            ['Psicopatología Infantil y de la Adolescencia',                            3],
            ['Evaluación y Diagnóstico Psicológico',                                    3],
            ['Psicología de la Personalidad',                                           3],
            ['Técnicas de Intervención y Tratamiento Psicológico',                      3],
            ['Psicología de la Salud',                                                  3],
            ['Neuropsicología Clínica',                                                 3],
            ['Psicología Jurídica y Forense',                                           3],
            ['Ética y Deontología Profesional',                                         3],
            ['Diseños de Intervención Psicosocial',                                     4],
            ['Psicología Clínica Aplicada',                                             4],
            ['Psicofarmacología Aplicada',                                              4],
            ['Optativas de Especialización',                                            4],
            ['Prácticas Externas Obligatorias',                                         4],
            ['Trabajo Fin de Grado (TFG)',                                              4],
        ] as [$name, $year]) {
            $s = new Subject();
            $s->setName($name)->setYear($year)->setDegree($psico);
            $manager->persist($s);
        }

        // Odontología (5 años)
        $odonto = new Degree();
        $odonto->setName('Grado en Odontología')->setUniversity($uemc);
        $manager->persist($odonto);
        foreach ([
            ['Anatomía Humana General y de la Cabeza y Cuello',                        1],
            ['Biología Celular y Genética',                                             1],
            ['Bioquímica General',                                                      1],
            ['Histología General y Embriología Oral',                                   1],
            ['Expresión Oral y Escrita',                                                1],
            ['Fisiología Humana',                                                       1],
            ['Anatomía Dental y Oclusión',                                              1],
            ['Microbiología e Inmunología Oral',                                        1],
            ['Psicología del Paciente y de la Comunicación',                            1],
            ['Bioestadística',                                                          1],
            ['Patología General Médico-Quirúrgica',                                     2],
            ['Farmacología General',                                                    2],
            ['Materiales Odontológicos',                                                2],
            ['Ergonomía e Instrumental Odontológico',                                   2],
            ['Epidemiología y Salud Pública Oral',                                      2],
            ['Radiodiagnóstico y Protección Radiológica',                               2],
            ['Anatomía Patológica General',                                             2],
            ['Introducción a la Práctica Clínica Odontológica',                         2],
            ['Operatoria Dental Preclínica I',                                          2],
            ['Inglés Sanitario',                                                        2],
            ['Operatoria Dental Preclínica II',                                         3],
            ['Prótesis Estomatológica I',                                               3],
            ['Terapéutica Farmacológica en Odontología',                                3],
            ['Patología y Terapéutica Dental I',                                        3],
            ['Endodoncia Preclínica',                                                   3],
            ['Patología y Terapéutica Dental II',                                       3],
            ['Prótesis Estomatológica II',                                              3],
            ['Cirugía Bucal I',                                                         3],
            ['Periodoncia I',                                                           3],
            ['Medicina Bucal I',                                                        3],
            ['Clínica Odontológica Integrada de Adultos I',                             4],
            ['Cirugía Bucal II',                                                        4],
            ['Periodoncia II',                                                          4],
            ['Medicina Bucal II',                                                       4],
            ['Ortodoncia I',                                                            4],
            ['Odontopediatría I',                                                       4],
            ['Prótesis Estomatológica III',                                             4],
            ['Ortodoncia II',                                                           4],
            ['Gerodontología y Pacientes Especiales',                                   4],
            ['Ética y Odontología Legal',                                               4],
            ['Clínica Odontológica Integrada de Adultos II',                            5],
            ['Odontopediatría II',                                                      5],
            ['Cirugía e Implanto-prótesis',                                             5],
            ['Odontología Preventiva y Comunitaria',                                    5],
            ['Asignaturas Optativas',                                                   5],
            ['Clínica Integrada Infantil',                                              5],
            ['Gestión y Marketing de la Clínica Dental',                                5],
            ['Prácticas Clínicas Tuteladas Finales',                                    5],
            ['Trabajo Fin de Grado (TFG)',                                              5],
        ] as [$name, $year]) {
            $s = new Subject();
            $s->setName($name)->setYear($year)->setDegree($odonto);
            $manager->persist($s);
        }

        // Nutrición Humana y Dietética
        $nutri = new Degree();
        $nutri->setName('Grado en Nutrición Humana y Dietética')->setUniversity($uemc);
        $manager->persist($nutri);
        foreach ([
            ['Anatomía y Embriología Humana',                                           1],
            ['Biología Celular y Genética',                                             1],
            ['Química General y Bioquímica',                                            1],
            ['Bromatología Básica (Ciencia de los alimentos)',                          1],
            ['Expresión Oral y Escrita',                                                1],
            ['Fisiología Humana',                                                       1],
            ['Fisiología de la Nutrición',                                              1],
            ['Estadística Aplicada',                                                    1],
            ['Antropología de la Alimentación',                                         1],
            ['Competencia Digital',                                                     1],
            ['Microbiología y Parasitología Alimentaria',                               2],
            ['Bioquímica Metabólica y Nutricional',                                     2],
            ['Toxicología Alimentaria',                                                 2],
            ['Composición de los Alimentos y Bromatología Avanzada',                   2],
            ['Inglés Profesional',                                                      2],
            ['Fisiopatología Aplicada a la Nutrición',                                  2],
            ['Evaluación del Estado Nutricional',                                       2],
            ['Dietética General y Planificación Alimentaria',                           2],
            ['Higiene y Seguridad Alimentaria',                                         2],
            ['Psicología del Comportamiento Alimentario',                               2],
            ['Dietoterapia I (Patologías cardiovasculares, metabólicas y renales)',     3],
            ['Nutrición Comunitaria y Salud Pública',                                   3],
            ['Alimentación en las Etapas de la Vida',                                   3],
            ['Restauración Colectiva y Catering',                                       3],
            ['Trazabilidad y Legislación Alimentaria',                                  3],
            ['Dietoterapia II (Digestivo, oncología, alergias y soporte enteral/parenteral)', 3],
            ['Nutrición Deportiva Avanzada',                                            3],
            ['Innovación y Desarrollo de Alimentos Funcionales',                        3],
            ['Educación Nutricional y Técnicas de Comunicación',                        3],
            ['Ética y Deontología',                                                     3],
            ['Farmacología y Nutrición (Interacciones alimento-medicamento)',            4],
            ['Gestión y Calidad en Servicios de Nutrición',                             4],
            ['Genómica Nutricional y Metabolómica',                                     4],
            ['Asignaturas Optativas',                                                   4],
            ['Prácticas Externas Obligatorias',                                         4],
            ['Trabajo Fin de Grado (TFG)',                                              4],
        ] as [$name, $year]) {
            $s = new Subject();
            $s->setName($name)->setYear($year)->setDegree($nutri);
            $manager->persist($s);
        }

        // Terapia Ocupacional
        $to = new Degree();
        $to->setName('Grado en Terapia Ocupacional')->setUniversity($uemc);
        $manager->persist($to);
        foreach ([
            ['Anatomía Humana Funcional I',                                             1],
            ['Fisiología Humana',                                                       1],
            ['Fundamentos Conceptuales de la Terapia Ocupacional',                      1],
            ['Cinesiología y Biomecánica Humana',                                       1],
            ['Expresión Oral y Escrita',                                                1],
            ['Anatomía Humana Funcional II',                                            1],
            ['Psicología del Ciclo Vital',                                              1],
            ['Sociología y Antropología de la Salud',                                   1],
            ['Actividades para la Autonomía Personal I',                                1],
            ['Estadística y Métodos de Investigación',                                  1],
            ['Afecciones Médico-Quirúrgicas I',                                         2],
            ['Psicopatología y Salud Mental',                                           2],
            ['Actividades para la Autonomía Personal II',                               2],
            ['Modelos y Marcos de Referencia en Terapia Ocupacional',                   2],
            ['Competencia Digital',                                                     2],
            ['Afecciones Médico-Quirúrgicas II',                                        2],
            ['Neuropsicología Aplicada',                                                2],
            ['Evaluación y Diagnóstico en Terapia Ocupacional',                         2],
            ['Tecnología Asistencial, Adaptaciones del Entorno y Accesibilidad',        2],
            ['Inglés Profesional',                                                      2],
            ['Terapia Ocupacional en Disfunciones Físicas del Adulto',                  3],
            ['Terapia Ocupacional en Salud Mental',                                     3],
            ['Terapia Ocupacional en la Infancia y Adolescencia',                       3],
            ['Estancias Clínicas I',                                                    3],
            ['Terapia Ocupacional en la Vejez (Geriatría)',                             3],
            ['Terapia Ocupacional en la Comunidad y Exclusión Social',                  3],
            ['Ética, Deontología y Legislación Sanitaria',                              3],
            ['Estancias Clínicas II',                                                   3],
            ['Ergonomía y Reincorporación Laboral',                                     4],
            ['Gestión y Planificación de Servicios de Terapia Ocupacional',             4],
            ['Estancias Clínicas III',                                                  4],
            ['Asignaturas Optativas',                                                   4],
            ['Estancias Clínicas IV',                                                   4],
            ['Trabajo Fin de Grado (TFG)',                                              4],
        ] as [$name, $year]) {
            $s = new Subject();
            $s->setName($name)->setYear($year)->setDegree($to);
            $manager->persist($s);
        }

        // ── UEMC: Facultad de Ciencias Sociales ──────────────────────────────

        // Derecho
        $der = new Degree();
        $der->setName('Grado en Derecho')->setUniversity($uemc);
        $manager->persist($der);
        foreach ([
            ['Derecho Romano',                                                                      1],
            ['Historia del Derecho',                                                                1],
            ['Derecho Constitucional I (Teoría del Estado y Derechos Fundamentales)',               1],
            ['Introducción al Derecho Procesal',                                                    1],
            ['Expresión Oral y Escrita',                                                            1],
            ['Derecho Constitucional II (Organización de Poderes)',                                 1],
            ['Teoría del Derecho',                                                                  1],
            ['Derecho Civil I (Parte General y Persona)',                                           1],
            ['Economía Política',                                                                   1],
            ['Competencia Digital',                                                                 1],
            ['Derecho Civil II (Obligaciones y Contratos)',                                         2],
            ['Derecho Penal I (Parte General)',                                                     2],
            ['Derecho Administrativo I',                                                            2],
            ['Derecho Eclesiástico del Estado',                                                     2],
            ['Inglés Jurídico',                                                                     2],
            ['Derecho Penal II (Delitos)',                                                          2],
            ['Derecho Administrativo II',                                                           2],
            ['Derecho Procesal Civil I',                                                            2],
            ['Derecho Civil III (Derechos Reales)',                                                 2],
            ['Derecho Internacional Público',                                                       2],
            ['Derecho Procesal Civil II',                                                           3],
            ['Derecho Mercantil I',                                                                 3],
            ['Derecho del Trabajo y de la Seguridad Social I',                                     3],
            ['Derecho Financiero y Tributario I',                                                   3],
            ['Derecho Internacional Privado',                                                       3],
            ['Derecho Mercantil II',                                                                3],
            ['Derecho del Trabajo II',                                                              3],
            ['Derecho Financiero y Tributario II',                                                  3],
            ['Derecho Procesal Penal',                                                              3],
            ['Filosofía del Derecho',                                                               3],
            ['Práctica Jurídica Civil y Penal',                                                     4],
            ['Práctica Jurídica Contencioso-Administrativa y Laboral',                              4],
            ['Deontología Profesional',                                                             4],
            ['Asignaturas Optativas de Especialización',                                            4],
            ['Prácticas Externas Obligatorias',                                                     4],
            ['Trabajo Fin de Grado (TFG)',                                                          4],
        ] as [$name, $year]) {
            $s = new Subject();
            $s->setName($name)->setYear($year)->setDegree($der);
            $manager->persist($s);
        }

        // Periodismo
        $perio = new Degree();
        $perio->setName('Grado en Periodismo')->setUniversity($uemc);
        $manager->persist($perio);
        foreach ([
            ['Teoría de la Comunicación',                                                           1],
            ['Lengua Española para Comunicadores',                                                  1],
            ['Historia Contemporánea y Medios de Comunicación',                                    1],
            ['Introducción al Periodismo',                                                          1],
            ['Expresión Oral y Escrita',                                                            1],
            ['Documentación Informativa',                                                           1],
            ['Estructura del Sistema de Comunicación',                                              1],
            ['Derecho de la Información',                                                           1],
            ['Tecnología de los Medios Escritos',                                                   1],
            ['Competencia Digital',                                                                 1],
            ['Teoría y Práctica del Periodismo Impreso',                                            2],
            ['Información en Radio',                                                                2],
            ['Fotografía Informativa',                                                              2],
            ['Sociología y Opinión Pública',                                                        2],
            ['Inglés para Periodistas',                                                             2],
            ['Periodismo Especializado',                                                            2],
            ['Información en Televisión',                                                           2],
            ['Diseño y Maquetación Periodística',                                                   2],
            ['Economía Política y del Sector de la Comunicación',                                  2],
            ['Ética y Deontología Periodística',                                                    2],
            ['Periodismo Digital y Nuevos Medios',                                                  3],
            ['Periodismo de Investigación y Datos',                                                 3],
            ['Locución y Presentación en Medios Audiovisuales',                                     3],
            ['Técnicas de Edición en Radio y TV',                                                   3],
            ['Gabinetes de Comunicación',                                                           3],
            ['Periodismo Local y Proximidad',                                                       3],
            ['Análisis de la Actualidad Política y Económica',                                     3],
            ['Gestión de Empresas Periodísticas',                                                   3],
            ['Producción Informativa Transmedia',                                                   3],
            ['Estilos y Géneros Periodísticos Avanzados',                                           3],
            ['Dirección de Medios y Nuevos Modelos de Negocio',                                    4],
            ['Corresponsalías y Coberturas Especiales',                                             4],
            ['Asignaturas Optativas',                                                               4],
            ['Prácticas Externas Obligatorias',                                                     4],
            ['Trabajo Fin de Grado (TFG)',                                                          4],
        ] as [$name, $year]) {
            $s = new Subject();
            $s->setName($name)->setYear($year)->setDegree($perio);
            $manager->persist($s);
        }

        // Comunicación Audiovisual
        $cav = new Degree();
        $cav->setName('Grado en Comunicación Audiovisual')->setUniversity($uemc);
        $manager->persist($cav);
        foreach ([
            ['Teoría e Historia de los Medios Audiovisuales',                                      1],
            ['Lenguaje Audiovisual',                                                                1],
            ['Narrativa Audiovisual',                                                               1],
            ['Cultura Visual y Tecnologías Digitales',                                              1],
            ['Expresión Oral y Escrita',                                                            1],
            ['Estructura del Mercado Audiovisual',                                                  1],
            ['Estética y Crítica del Cine y la TV',                                                 1],
            ['Guion Audiovisual I',                                                                 1],
            ['Fundamentos de la Fotografía y la Luz',                                               1],
            ['Competencia Digital',                                                                 1],
            ['Guion Audiovisual II',                                                                2],
            ['Técnicas de Iluminación y Cámara',                                                   2],
            ['Tecnología y Sistemas de Audio',                                                      2],
            ['Teorías de la Comunicación Audiovisual',                                              2],
            ['Inglés Profesional',                                                                  2],
            ['Realización en Radio y Medios Sonoros',                                               2],
            ['Montaje y Edición de Vídeo',                                                         2],
            ['Postproducción Digital y Efectos Visuales',                                           2],
            ['Derecho Audiovisual y de la Propiedad Intelectual',                                  2],
            ['Ética y Deontología',                                                                 2],
            ['Realización Cinematográfica y de Ficción',                                            3],
            ['Producción y Gestión Audiovisual',                                                    3],
            ['Diseño de Formatos de Televisión',                                                    3],
            ['Animación y Grafismo Digital',                                                        3],
            ['Dirección de Arte',                                                                   3],
            ['Realización de Documentales y No Ficción',                                            3],
            ['Distribución y Exhibición Audiovisual',                                               3],
            ['Nuevas Tendencias en Medios Interactivos',                                            3],
            ['Programación y Audiencias',                                                           3],
            ['Creación de Proyectos Transmedia',                                                    3],
            ['Marketing y Promoción Audiovisual',                                                   4],
            ['Dirección y Realización Multicámara (Plató de TV)',                                   4],
            ['Asignaturas Optativas (Cine o Nuevos Medios)',                                        4],
            ['Prácticas Externas Obligatorias',                                                     4],
            ['Trabajo Fin de Grado (TFG)',                                                          4],
        ] as [$name, $year]) {
            $s = new Subject();
            $s->setName($name)->setYear($year)->setDegree($cav);
            $manager->persist($s);
        }

        // Publicidad y Relaciones Públicas
        $pub = new Degree();
        $pub->setName('Grado en Publicidad y Relaciones Públicas')->setUniversity($uemc);
        $manager->persist($pub);
        foreach ([
            ['Introducción a la Publicidad y las RRPP',                                            1],
            ['Teoría de la Comunicación y la Persuasión',                                          1],
            ['Fundamentos de Marketing',                                                            1],
            ['Psicología del Consumidor',                                                           1],
            ['Expresión Oral y Escrita',                                                            1],
            ['Historia de la Publicidad y las RRPP',                                               1],
            ['Lenguaje Publicitario y Redacción Creativa',                                          1],
            ['Derecho de la Publicidad y la Comunicación',                                         1],
            ['Sociología del Consumo',                                                              1],
            ['Competencia Digital',                                                                 1],
            ['Estructura de las Agencias de Publicidad y Consultoras de RRPP',                    2],
            ['Planificación de Medios Publicitarios I',                                             2],
            ['Diseño Gráfico y Maquetación',                                                        2],
            ['Dirección de Cuentas',                                                                2],
            ['Inglés para Publicistas',                                                             2],
            ['Planificación de Medios Publicitarios II',                                            2],
            ['Técnicas de Relaciones Públicas',                                                     2],
            ['Fotografía e Imagen Corporativa',                                                     2],
            ['Creatividad Publicitaria I',                                                          2],
            ['Ética y Deontología de la Comunicación',                                             2],
            ['Creatividad Publicitaria II (Campañas)',                                              3],
            ['Gestión de la Identidad y Reputación Corporativa',                                   3],
            ['Comunicación Interna y de Crisis',                                                    3],
            ['Producción y Realización de Piezas Publicitarias',                                   3],
            ['Marketing Digital y Social Media',                                                    3],
            ['Dirección de Comunicación (Dircom)',                                                  3],
            ['Investigación de Mercados y Eficacia Publicitaria',                                  3],
            ['Protocolo y Organización de Eventos',                                                3],
            ['Estrategia de Marca (Branding)',                                                      3],
            ['Métricas y Analítica Web',                                                            3],
            ['Neuromarketing Aplicado',                                                             4],
            ['Dirección Estratégica en Publicidad y RRPP',                                         4],
            ['Gestión de Eventos y Patrocinios',                                                    4],
            ['Asignaturas Optativas de Mención',                                                    4],
            ['Prácticas Externas Obligatorias',                                                     4],
            ['Trabajo Fin de Grado (TFG)',                                                          4],
        ] as [$name, $year]) {
            $s = new Subject();
            $s->setName($name)->setYear($year)->setDegree($pub);
            $manager->persist($s);
        }

        // Educación Primaria
        $edu = new Degree();
        $edu->setName('Grado en Educación Primaria')->setUniversity($uemc);
        $manager->persist($edu);
        foreach ([
            ['Psicología del Desarrollo en la Edad Escolar',                                       1],
            ['Sociología de la Educación',                                                          1],
            ['Teoría e Historia de la Escuela',                                                     1],
            ['Didáctica General',                                                                   1],
            ['Expresión Oral y Escrita',                                                            1],
            ['Organización del Centro Escolar',                                                     1],
            ['Psicología del Aprendizaje',                                                          1],
            ['Tecnologías Aplicadas a la Educación (TIC)',                                          1],
            ['Diversidad y Educación Inclusiva',                                                    1],
            ['Competencia Digital',                                                                 1],
            ['Didáctica de la Lengua Española en Primaria I',                                      2],
            ['Didáctica de las Matemáticas I',                                                      2],
            ['Educación Física y su Didáctica',                                                     2],
            ['Educación Musical y su Didáctica',                                                    2],
            ['Inglés para Docentes I',                                                              2],
            ['Didáctica de las Ciencias Sociales I',                                               2],
            ['Didáctica de las Ciencias Experimentales I',                                         2],
            ['Educación Plástica y Visual y su Didáctica',                                         2],
            ['Dificultades de Aprendizaje y Trastornos del Desarrollo',                            2],
            ['Prácticas Escolares I (Practicum I)',                                                 2],
            ['Didáctica de la Lengua Española II',                                                 3],
            ['Didáctica de las Matemáticas II',                                                     3],
            ['Didáctica de las Ciencias Sociales II',                                              3],
            ['Didáctica de las Ciencias Experimentales II',                                        3],
            ['Orientación, Tutoría y Familia',                                                      3],
            ['Prácticas Escolares II (Practicum II)',                                               3],
            ['Inglés para Docentes II',                                                             3],
            ['Innovación e Investigación Educativa',                                                4],
            ['Asignaturas Optativas de Mención',                                                    4],
            ['Prácticas Escolares III (Practicum III)',                                             4],
            ['Trabajo Fin de Grado (TFG)',                                                          4],
        ] as [$name, $year]) {
            $s = new Subject();
            $s->setName($name)->setYear($year)->setDegree($edu);
            $manager->persist($s);
        }

        $manager->flush();
    }

    private function addDomain(ObjectManager $manager, University $university, string $domain, UniversityDomainKind $kind = UniversityDomainKind::Student): void
    {
        $manager->persist((new UniversityDomain())->setUniversity($university)->setDomain($domain)->setKind($kind));
    }
}
