<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureLecturerTitleProposalsEnabled;
use Illuminate\Auth\GenericUser;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LecturerTitleProposalsVisibilityTest extends TestCase
{
    protected function setUp()
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'thesis.lecturer_title_proposals_enabled' => false,
        ]);
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        Schema::create('t_mst_mahasiswa', function (Blueprint $table) {
            $table->string('C_NPM')->primary();
            $table->string('NAMA_MAHASISWA')->nullable();
        });
        Schema::create('t_mst_dosen', function (Blueprint $table) {
            $table->string('C_KODE_DOSEN')->primary();
            $table->string('NAMA_DOSEN')->nullable();
            $table->string('EMAIL')->nullable();
        });
        Schema::create('trt_usulan_judul', function (Blueprint $table) {
            $table->increments('usulan_judul_id');
            $table->string('C_NPM');
            $table->string('KODE_DOSEN');
            $table->string('judul');
        });
        DB::table('t_mst_mahasiswa')->insert(['C_NPM' => '13020250001', 'NAMA_MAHASISWA' => 'Mahasiswa']);
        DB::table('t_mst_dosen')->insert(['C_KODE_DOSEN' => 'DOSEN1', 'NAMA_DOSEN' => 'Dosen']);
        DB::table('trt_usulan_judul')->insert([
            'C_NPM' => '13020250001', 'KODE_DOSEN' => 'DOSEN1', 'judul' => 'Usulan lama',
        ]);
    }

    public function testLecturerRoutesAreUnavailableAndCannotCreateOrDeleteProposals()
    {
        $this->actingAs($this->user('DOSEN1', 7));

        $this->get('/dsn/usul_judul')->assertStatus(404);
        $this->get('/dsn/add_usul_judul')->assertStatus(404);
        $this->post('/dsn/usul_judul_post', [
            'penerima_id' => ['13020250001'], 'usulan_judul' => 'Usulan baru', 'jenis_tugas_akhir_id' => 1,
        ])->assertStatus(404);
        $this->get('/dsn/usul_judul/delete/1')->assertStatus(404);

        $this->assertDatabaseHas('trt_usulan_judul', ['usulan_judul_id' => 1, 'judul' => 'Usulan lama']);
        $this->assertSame(1, DB::table('trt_usulan_judul')->count());
    }

    public function testStudentCannotOpenLecturerProposalRoutesDirectly()
    {
        $this->actingAs($this->user('13020250001', 8))
            ->withSession(['login_as_source_user_level' => 5, 'login_as_source_user_id' => 1]);

        $this->get('/mhs/usulan_judul_calon_pembimbing')->assertStatus(404);
        $this->get('/mhs/usulan_judul_calon_pembimbing/DOSEN1')->assertStatus(404);
        $this->get('/mhs/usulan_judul_anak_bimbingan')->assertStatus(404);

        foreach (['/mhs/pengajuan_topik', '/mhs/usulan_judul_semua_mahasiswa'] as $uri) {
            $route = $this->app['router']->getRoutes()->match(Request::create($uri));
            $this->assertNotContains(EnsureLecturerTitleProposalsEnabled::class, $route->gatherMiddleware());
        }
    }

    public function testMenusHideOnlyLecturerProposalsAndCanBeRestored()
    {
        Auth::guard()->setUser($this->user('DOSEN1', 7));
        $dosenView = view('tugasakhir.layouts.sidebardosen')->render();
        $this->assertStringNotContainsString('/dsn/usul_judul', $dosenView);
        $this->assertStringContainsString('/dsn/request_pembimbing', $dosenView);

        Auth::guard()->setUser($this->user('13020250001', 8));
        $studentView = view('tugasakhir.layouts.sidebarmhs')->render();
        $this->assertStringNotContainsString('/mhs/usulan_judul_calon_pembimbing', $studentView);
        $this->assertStringContainsString('/mhs/pengajuan_topik', $studentView);
        $this->assertStringContainsString('/mhs/usulan_judul_semua_mahasiswa', $studentView);

        config(['thesis.lecturer_title_proposals_enabled' => true]);
        $this->assertStringContainsString('/mhs/usulan_judul_calon_pembimbing', view('tugasakhir.layouts.sidebarmhs')->render());
        Auth::guard()->setUser($this->user('DOSEN1', 7));
        $this->assertStringContainsString('/dsn/usul_judul', view('tugasakhir.layouts.sidebardosen')->render());
        $response = (new EnsureLecturerTitleProposalsEnabled())->handle(Request::create('/'), function () {
            return response('enabled');
        });
        $this->assertSame('enabled', $response->getContent());
    }

    private function user($name, $level)
    {
        return new GenericUser(['id' => 1, 'name' => $name, 'email' => '', 'level' => $level]);
    }
}
