<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Database\OnlineAlgorithm;
use App\Database\OnlineDdlUnavailable;
use App\Database\OnlineSchema;
use App\Deploy\DestructiveMigrationGuard;
use Closure;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class OnlineSchemaTest extends TestCase
{
    use RefreshDatabase;

    private const string TABLE = 'ft_online_probe';

    /** @var list<string> */
    protected $connectionsToTransact = [];

    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists(self::TABLE);
        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('title');
            $table->integer('quantity');
            $table->text('note')->nullable();
            $table->index('tenant_id');
        });
        DB::table(self::TABLE)->insert([
            ['tenant_id' => 1, 'title' => 'a', 'quantity' => 1],
            ['tenant_id' => 2, 'title' => 'b', 'quantity' => 2],
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists(self::TABLE);

        parent::tearDown();
    }

    public function test_the_statements_request_the_algorithm_and_lock(): void
    {
        $statements = OnlineSchema::statements(DB::connection(), self::TABLE, function (Blueprint $table): void {
            $table->string('name')->nullable();
            $table->index('name');
        }, OnlineAlgorithm::Inplace);

        $this->assertNotEmpty($statements);

        foreach ($statements as $statement) {
            $this->assertStringStartsWith('alter table `'.self::TABLE.'`', $statement);
            $this->assertStringEndsWith(', algorithm=inplace, lock=none', $statement);
        }
    }

    public function test_instant_changes_run_on_mariadb(): void
    {
        OnlineSchema::table(self::TABLE, function (Blueprint $table): void {
            $table->string('name')->nullable();
            $table->boolean('archived')->default(false);
        });
        OnlineSchema::table(self::TABLE, fn (Blueprint $table) => $table->renameColumn('archived', 'is_archived'));
        OnlineSchema::table(self::TABLE, fn (Blueprint $table) => $table->dropColumn('note'));

        $this->assertTrue(Schema::hasColumns(self::TABLE, ['name', 'is_archived']));
        $this->assertFalse(Schema::hasColumn(self::TABLE, 'note'));
        $this->assertSame(2, DB::table(self::TABLE)->where('is_archived', false)->count());
    }

    public function test_inplace_changes_without_a_lock_run_on_mariadb(): void
    {
        OnlineSchema::table(self::TABLE, fn (Blueprint $table) => $table->string('title')->nullable()->change(), OnlineAlgorithm::Inplace);
        OnlineSchema::table(self::TABLE, fn (Blueprint $table) => $table->index(['tenant_id', 'title']), OnlineAlgorithm::Inplace);

        DB::table(self::TABLE)->insert(['tenant_id' => 3, 'title' => null, 'quantity' => 3]);

        $this->assertSame(3, DB::table(self::TABLE)->count());
        $this->assertTrue(Schema::hasIndex(self::TABLE, ['tenant_id', 'title']));
    }

    /**
     * @return iterable<string, array{Closure(Blueprint): mixed, OnlineAlgorithm}>
     */
    public static function changesThatNeedALock(): iterable
    {
        yield 'column type change, instant' => [fn (Blueprint $table) => $table->bigInteger('quantity')->change(), OnlineAlgorithm::Instant];
        yield 'column type change, inplace' => [fn (Blueprint $table) => $table->bigInteger('quantity')->change(), OnlineAlgorithm::Inplace];
        yield 'index, instant' => [fn (Blueprint $table) => $table->index('title'), OnlineAlgorithm::Instant];
        yield 'not null to null, instant' => [fn (Blueprint $table) => $table->string('title')->nullable()->change(), OnlineAlgorithm::Instant];
        yield 'fulltext index, inplace' => [fn (Blueprint $table) => $table->fullText('title'), OnlineAlgorithm::Inplace];
    }

    /**
     * @param  Closure(Blueprint): mixed  $change
     */
    #[DataProvider('changesThatNeedALock')]
    public function test_a_change_that_needs_a_lock_fails_instead_of_locking(Closure $change, OnlineAlgorithm $algorithm): void
    {
        $before = $this->createTableStatement();

        try {
            OnlineSchema::table(self::TABLE, $change, $algorithm);
            $this->fail('The change should not run online.');
        } catch (OnlineDdlUnavailable $exception) {
            $this->assertStringContainsString($algorithm->clause(), $exception->getMessage());
        }

        $this->assertSame($before, $this->createTableStatement());
    }

    public function test_raw_alter_specifications_get_the_clause(): void
    {
        OnlineSchema::alter(self::TABLE, 'add `code` varchar(32) null');

        $this->assertTrue(Schema::hasColumn(self::TABLE, 'code'));

        $this->expectException(OnlineDdlUnavailable::class);
        OnlineSchema::alter(self::TABLE, 'modify `quantity` bigint not null', OnlineAlgorithm::Inplace);
    }

    public function test_statements_other_than_alter_table_are_rejected(): void
    {
        $this->expectException(OnlineDdlUnavailable::class);

        OnlineSchema::table('ft_online_probe_new', function (Blueprint $table): void {
            $table->create();
            $table->id();
        });
    }

    public function test_drops_are_idempotent(): void
    {
        $statements = OnlineSchema::statements(DB::connection(), self::TABLE, function (Blueprint $table): void {
            $table->dropColumn('note');
            $table->dropIndex(['tenant_id']);
        }, OnlineAlgorithm::Instant);

        $this->assertStringContainsString('drop column if exists `note`', implode(' ', $statements));
        $this->assertStringContainsString('drop index if exists `ft_online_probe_tenant_id_index`', implode(' ', $statements));

        OnlineSchema::table(self::TABLE, fn (Blueprint $table) => $table->dropColumn('note'));
        OnlineSchema::table(self::TABLE, fn (Blueprint $table) => $table->dropColumn('note'));

        $this->assertFalse(Schema::hasColumn(self::TABLE, 'note'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function unsafeAlterInput(): iterable
    {
        yield 'statement separator' => [self::TABLE, 'add `a` int null; drop table users'];
        yield 'line comment' => [self::TABLE, 'add `a` int null -- x'];
        yield 'hash comment' => [self::TABLE, 'add `a` int null # x'];
        yield 'block comment' => [self::TABLE, 'add `a` int /* x */ null'];
        yield 'backslash' => [self::TABLE, "add `a` varchar(5) default '\\'"];
        yield 'own algorithm clause' => [self::TABLE, 'add `a` int null, algorithm=copy'];
        yield 'own lock clause' => [self::TABLE, 'add `a` int null, lock=exclusive'];
        yield 'unbalanced quote' => [self::TABLE, 'add `a int null'];
        yield 'empty' => [self::TABLE, ' '];
        yield 'table name' => ['ft_online_probe`; drop table users; --', 'add `a` int null'];
    }

    #[DataProvider('unsafeAlterInput')]
    public function test_raw_alter_input_is_validated(string $table, string $specification): void
    {
        $this->expectException(InvalidArgumentException::class);

        OnlineSchema::alter($table, $specification);
    }

    public function test_the_destructive_guard_sees_online_drops(): void
    {
        $statements = OnlineSchema::statements(DB::connection(), self::TABLE, fn (Blueprint $table) => $table->dropColumn('note'), OnlineAlgorithm::Instant);

        $this->assertTrue(DestructiveMigrationGuard::isDestructive($statements[0]));
    }

    private function createTableStatement(): string
    {
        $row = (array) DB::selectOne('show create table `'.self::TABLE.'`');

        return (string) $row['Create Table'];
    }
}
