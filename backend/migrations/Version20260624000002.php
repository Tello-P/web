<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

// Datos reales: UEMC con sus dos grados y todas sus asignaturas.
// Usa gen_random_uuid() de PostgreSQL para los IDs (UUIDv4, válido para
// el tipo uuid de Doctrine). Las asignaturas se insertan en una sola
// sentencia por grado usando un CTE que resuelve el id del grado recién
// creado sin necesidad de subconsultas repetidas.
final class Version20260624000002 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Datos UEMC: universidad, Grado en Ingeniería Informática y Grado en Ingeniería de Organización Industrial con todas sus asignaturas.';
    }

    public function up(Schema $schema): void
    {
        // Universidad ─────────────────────────────────────────────────────────
        $this->addSql(<<<'SQL'
            INSERT INTO university (id, name, acronym, email_domain)
            VALUES (gen_random_uuid(), 'Universidad Europea Miguel de Cervantes', 'UEMC', 'alumnos.uemc.es')
            ON CONFLICT (email_domain) DO NOTHING
        SQL);

        // Grado en Ingeniería Informática ────────────────────────────────────
        $this->addSql(<<<'SQL'
            WITH uni AS (
                SELECT id FROM university WHERE email_domain = 'alumnos.uemc.es'
            ),
            deg AS (
                INSERT INTO degree (id, name, university_id)
                SELECT gen_random_uuid(), 'Grado en Ingeniería Informática', uni.id FROM uni
                RETURNING id
            )
            INSERT INTO subject (id, name, year, degree_id)
            SELECT gen_random_uuid(), s.name, s.year, deg.id
            FROM deg, (VALUES
                ('Fundamentos de Informática I',            1),
                ('Fundamentos Matemáticos I',               1),
                ('Economía de la Empresa',                  1),
                ('Fundamentos de Programación I',           1),
                ('Competencia Digital',                     1),
                ('Fundamentos de Informática II',           1),
                ('Fundamentos Matemáticos II',              1),
                ('Legislación Informática',                 1),
                ('Fundamentos Físicos',                     1),
                ('Fundamentos de Programación II',          1),
                ('Estructura de Computadores',              2),
                ('Estructuras de Datos',                    2),
                ('Ingeniería del Software I',               2),
                ('Sistemas Operativos',                     2),
                ('Matemática Discreta',                     2),
                ('Métodos y Técnicas de Programación Avanzada', 2),
                ('Ampliación de Sistemas Operativos',       2),
                ('Ingeniería del Software II',              2),
                ('Estadística',                             2),
                ('Professional English (Inglés Profesional)', 2),
                ('Bases de Datos I',                        3),
                ('Inteligencia Artificial',                 3),
                ('Redes de Comunicaciones',                 3),
                ('Desarrollo Web I',                        3),
                ('Ciclo de Vida Seguro de Software',        3),
                ('Introducción al Big Data',                3),
                ('Fundamentos de Seguridad Informática y Criptografía', 3),
                ('Desarrollo Web II',                       3),
                ('Bases de Datos II',                       3),
                ('Ampliación de Ingeniería del Software',   3),
                ('Sistemas Operativos Empresariales',       3),
                ('Prácticas Externas',                      4),
                ('Gestión de Proyectos',                    4),
                ('Ampliación de Inteligencia Artificial',   4),
                ('Ataques a Sistemas Informáticos',         4),
                ('Herramientas de Soporte al Aprendizaje Automático', 4),
                ('Innovación y Emprendimiento',             4),
                ('Comunicación Eficaz',                     4),
                ('Trabajo Fin de Grado (TFG)',              4),
                ('Defensa de Sistemas Informáticos',        4),
                ('Desarrollo de Aplicaciones de Aprendizaje Automático', 4),
                ('Sostenibilidad y Compromiso Social',      4)
            ) AS s(name, year)
        SQL);

        // Grado en Ingeniería de Organización Industrial ──────────────────────
        $this->addSql(<<<'SQL'
            WITH uni AS (
                SELECT id FROM university WHERE email_domain = 'alumnos.uemc.es'
            ),
            deg AS (
                INSERT INTO degree (id, name, university_id)
                SELECT gen_random_uuid(), 'Grado en Ingeniería de Organización Industrial', uni.id FROM uni
                RETURNING id
            )
            INSERT INTO subject (id, name, year, degree_id)
            SELECT gen_random_uuid(), s.name, s.year, deg.id
            FROM deg, (VALUES
                ('Fundamentos Matemáticos',                         1),
                ('Física I',                                        1),
                ('Economía de la Empresa',                          1),
                ('Química de la Ingeniería',                        1),
                ('TICs para la Gestión de la Empresa',              1),
                ('Fundamentos Matemáticos II',                      1),
                ('Física II',                                       1),
                ('Fundamentos de Programación',                     1),
                ('Business English',                                1),
                ('Expresión Gráfica y DAO',                         1),
                ('Termodinámica',                                    2),
                ('Tecnología Eléctrica',                            2),
                ('Microeconomía',                                    2),
                ('Marketing',                                        2),
                ('Contabilidad',                                     2),
                ('Mecánica de Fluidos',                              2),
                ('Tecnología Electrónica',                           2),
                ('Elasticidad y Resistencia de Materiales',          2),
                ('Estadística',                                      2),
                ('Professional English',                             2),
                ('Automática',                                       3),
                ('Estrategia Empresarial',                           3),
                ('Métodos Cuantitativos de Organización I',          3),
                ('Organización de Operaciones y Sistemas de Producción Industrial', 3),
                ('Técnicas de Comunicación Eficaz',                  3),
                ('Derecho Mercantil',                                3),
                ('Inglés Técnico I',                                 3),
                ('Inteligencia Artificial',                          3),
                ('Medio Ambiente y Energías Renovables',             3),
                ('Finanzas',                                         3),
                ('Métodos Cuantitativos de Organización II',         3),
                ('Gestión de Recursos Humanos',                      3),
                ('Modelos de Negocio de Base Tecnológica',           3),
                ('Marketing Digital',                                3),
                ('Sistemas de Información',                          3),
                ('Diseño de Construcciones Industriales',            3),
                ('Dirección y Liderazgo de Equipo',                  4),
                ('Gestión de Proyectos',                             4),
                ('Iniciativa Emprendedora y Creación de Empresas',   4),
                ('Prácticas Externas I',                             4),
                ('Trabajo Fin de Grado (TFG)',                       4),
                ('Prevención de Riesgos Laborales',                  4),
                ('Producción y Logística',                           4),
                ('Inglés Técnico II',                                4)
            ) AS s(name, year)
        SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            DELETE FROM subject WHERE degree_id IN (
                SELECT d.id FROM degree d
                JOIN university u ON d.university_id = u.id
                WHERE u.email_domain = 'alumnos.uemc.es'
            )
        SQL);
        $this->addSql(<<<'SQL'
            DELETE FROM degree WHERE university_id = (
                SELECT id FROM university WHERE email_domain = 'alumnos.uemc.es'
            )
        SQL);
        $this->addSql("DELETE FROM university WHERE email_domain = 'alumnos.uemc.es'");
    }
}
