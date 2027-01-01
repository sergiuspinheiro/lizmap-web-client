<?php

use Lizmap\App\ModuleTables;
use Lizmap\Participation\Contribution;
use Lizmap\Participation\ParticipationStore;
use Lizmap\Users\UserData;
use PHPUnit\Framework\TestCase;

/**
 * The personal data of the modules, in a temporary database.
 *
 * @internal
 *
 * @coversNothing
 */
class PersonalDataTest extends TestCase
{
    /** Table of the version without the time to keep the contributions */
    protected const OLD_TABLE = 'CREATE TABLE lizmap_participation(id integer PRIMARY KEY, repository text NOT NULL,
        project text NOT NULL, title text NOT NULL, intro text NOT NULL, categories text NOT NULL, privacy text NOT NULL,
        opens text, closes text, published integer NOT NULL DEFAULT 0, created text NOT NULL)';

    /** @var string */
    protected $file;


    /** @var jDbConnection */
    protected $db;

    protected function setUp(): void
    {
        jApp::saveContext();
        jApp::setConfig(jConfigCompiler::read('index/config.ini.php', true, true, 'index.php'));
        $this->file = tempnam(sys_get_temp_dir(), 'lizmap-data');
        foreach (array('jauth', 'default') as $profile) {
            jProfiles::createVirtualProfile('jdb', $profile, array('driver' => 'sqlite3', 'database' => $this->file));
        }
        $this->db = jDb::getConnection('jauth');
    }

    protected function tearDown(): void
    {
        @unlink(jApp::tempPath('lizmap_participation3.created'));
        jProfiles::clear();
        jApp::restoreContext();
        @unlink($this->file);
    }

    protected function createParticipation(): void
    {
        // The tables are created here, and the rights are not needed
        jFile::createDir(jApp::tempPath());
        touch(jApp::tempPath('lizmap_participation3.created'));
        $this->db->exec(self::OLD_TABLE);
        foreach (array(1, 2, 3) as $id) {
            $this->db->exec("INSERT INTO lizmap_participation VALUES ({$id}, 'r', 'p', 'T', '', '', 'x', NULL, '2026-01-31', 1, '2026-01-01 00:00:00')");
        }
        $add = new ReflectionMethod(ParticipationStore::class, 'addColumns');
        $add->invoke(null, $this->db);
        // Nothing to do the second time
        $add->invoke(null, $this->db);
        $this->db->tools()->execSQLScript(jApp::getModulePath('lizmap').'/install/sql/lizmapparticipation.sqlite.sql');
        $token = 0;
        foreach (array(1, 2, 3) as $id) {
            foreach (array(array('approved', null), array('approved', 'Edited'), array('pending', null), array('rejected', null)) as $values) {
                list($status, $edited) = $values;
                $edited = $edited ? "'{$edited}'" : 'NULL';
                $this->db->exec("INSERT INTO lizmap_contribution (participation, lon, lat, category, text, published_text, status, token, created)
                    VALUES ({$id}, 0, 0, '', 'Original', {$edited}, '{$status}', '".(++$token)."', '2026-01-02 00:00:00')");
            }
        }
    }

    public function testTimeOfTheContributions(): void
    {
        $this->createParticipation();
        // 1: no deadline, 2: only what is not public, 3: everything
        $this->db->exec('UPDATE lizmap_participation SET private_retention = 6 WHERE id = 2');
        $this->db->exec('UPDATE lizmap_participation SET retention = 12, private_retention = 6 WHERE id = 3');
        $dao = ParticipationStore::contributionDao();
        $counts = static fn () => array_map(static fn ($id) => (int) $dao->countByParticipation($id), array(1, 2, 3));

        $this->assertSame(0, ParticipationStore::clean('2026-07-31'));
        $this->assertSame(array(4, 4, 4), $counts());
        $this->assertSame(6, ParticipationStore::clean('2026-08-01'));
        $this->assertSame(array(4, 2, 2), $counts());
        $this->assertSame(0, ParticipationStore::clean('2026-08-02'));

        // The published contributions did not change
        list($plain, $edited) = iterator_to_array($dao->findByParticipation(2), false);
        $this->assertSame('Original', Contribution::published($plain)['text']);
        $this->assertSame('', $edited->text);
        $this->assertSame('Edited', Contribution::published($edited)['text']);
        $this->assertTrue(Contribution::published($edited)['edited']);

        $this->assertSame(2, ParticipationStore::clean('2027-02-01'));
        $this->assertSame(array(4, 2, 0), $counts());
        $this->assertCount(3, ParticipationStore::all());
    }

    public function testDeletedUser(): void
    {
        $tools = $this->db->tools();
        foreach (array('lizmapview', 'lizmapviewshare') as $script) {
            $tools->execSQLScript(jApp::getModulePath('lizmap').'/install/sql/'.$script.'.sqlite.sql');
        }
        foreach (array(1 => 'ana', 2 => 'rui') as $id => $login) {
            $this->db->exec("INSERT INTO lizmap_map_view (id, usr_login, vname, vmap, vconfig) VALUES ({$id}, '{$login}', 'V', 'r:p', '{}')");
        }
        foreach (array("1, 'user', 'rui'", "2, 'user', 'ana'", "2, 'user', 'eva'", "2, 'group', 'ana'") as $values) {
            $this->db->exec('INSERT INTO lizmap_map_view_share (view_id, target_type, target) VALUES ('.$values.')');
        }
        UserData::deleteViews($this->db, 'ana');
        $this->assertSame(array('rui'), array_column($this->db->query('SELECT usr_login FROM lizmap_map_view')->fetchAll(), 'usr_login'));
        $shares = array_map(static fn ($share) => $share->view_id.$share->target_type.$share->target, $this->db->query('SELECT * FROM lizmap_map_view_share ORDER BY id')->fetchAll());
        $this->assertSame(array('2usereva', '2groupana'), $shares);

        // The module was never used
        $this->assertFalse(ModuleTables::exists($this->db, 'lizmap_user_import'));
        UserData::deleteFrom($this->db, 'lizmap_user_import', "o'neil");
    }

    public function testSearchOfTheModeration(): void
    {
        $this->createParticipation();
        $this->db->exec("UPDATE lizmap_contribution SET text = 'Mais 100% Árvores', category = 'Verde' WHERE id = 3");
        $ids = static fn ($status, $search, $category = '') => array_map(
            static fn ($record) => (int) $record->id,
            ParticipationStore::search(1, $status, $search, $category, 1)['records']
        );
        $this->assertSame(array(1, 2), $ids('approved', ''));
        $this->assertSame(array(2), $ids('approved', 'EDITED'));
        $this->assertSame(array(3), $ids('pending', '100%'));
        $this->assertSame(array(3), $ids('pending', '3'));
        $this->assertSame(array(), $ids('pending', '1_0'));
        $this->assertSame(array(), $ids('pending', "x' OR 1=1 --"));
        $this->assertSame(array(3), $ids('pending', '', 'Verde'));
        $this->assertSame(array(), $ids('pending', '', 'Outra'));
        // After the last page
        $this->assertSame(1, ParticipationStore::search(1, 'pending', '', '', 9)['page']);
    }

    public function testEmails(): void
    {
        $this->assertSame(array('a@example.org', 'b@example.org'), ParticipationStore::emails("a@example.org, b@example.org\na@example.org"));
        $this->assertSame(array(), ParticipationStore::emails(''));
        $this->assertNull(ParticipationStore::emails('a@example.org, b'));
        $this->assertNull(ParticipationStore::emails('1@a.pt 2@a.pt 3@a.pt 4@a.pt 5@a.pt 6@a.pt'));
    }
}
