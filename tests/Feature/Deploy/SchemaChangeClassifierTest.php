<?php

declare(strict_types=1);

namespace Tests\Feature\Deploy;

use App\Console\Commands\DeployMigrate;
use App\Database\OnlineAlgorithm;
use App\Database\OnlineSchema;
use App\Deploy\SchemaChangeClassifier;
use Closure;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class SchemaChangeClassifierTest extends TestCase
{
    use RefreshDatabase;

    private const string TABLE = 'ft_classifier_probe';

    /** @var list<string> */
    protected $connectionsToTransact = [];

    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists(self::TABLE);
        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->string('note')->nullable();
            $table->integer('quantity');
            $table->decimal('price', 8, 2)->nullable();
            $table->boolean('active')->default(true);
            $table->string('legacy_code')->collation('utf8mb4_bin')->nullable();
            $table->string('code')->unique();
            $table->index('quantity');
            $table->unsignedBigInteger('owner_id')->nullable();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists(self::TABLE);
        DB::table('migrations')->where('migration', 'like', '2099_%')->delete();

        parent::tearDown();
    }

    /**
     * @return iterable<string, array{Closure(Blueprint): mixed}>
     */
    public static function allowedChanges(): iterable
    {
        yield 'NOT NULL to NULL' => [fn (Blueprint $table) => $table->string('title')->nullable()->change()];
        yield 'longer varchar' => [fn (Blueprint $table) => $table->string('title', 500)->change()];
        yield 'longer and nullable' => [fn (Blueprint $table) => $table->string('note', 1000)->nullable()->change()];
        yield 'no-op' => [fn (Blueprint $table) => $table->integer('quantity')->change()];
        yield 'drop a plain index' => [fn (Blueprint $table) => $table->dropIndex(['quantity'])];
        yield 'add a column' => [fn (Blueprint $table) => $table->string('extra')->nullable()];
    }

    /**
     * @param  Closure(Blueprint): mixed  $change
     */
    #[DataProvider('allowedChanges')]
    public function test_relaxing_changes_are_expand_safe(Closure $change): void
    {
        foreach ($this->statements($change) as $statement) {
            $this->assertNull($this->classifier()->destructiveReason($statement), $statement);
        }
    }

    /**
     * @return iterable<string, array{Closure(Blueprint): mixed, string}>
     */
    public static function destructiveChanges(): iterable
    {
        yield 'shorter varchar' => [fn (Blueprint $table) => $table->string('title', 100)->change(), 'varchar shrinks'];
        yield 'NULL to NOT NULL' => [fn (Blueprint $table) => $table->string('note')->change(), 'NULL becomes NOT NULL'];
        yield 'integer type change' => [fn (Blueprint $table) => $table->bigInteger('quantity')->change(), 'type changes'];
        yield 'decimal precision change' => [fn (Blueprint $table) => $table->decimal('price', 6, 2)->nullable()->change(), 'type changes'];
        yield 'string to text' => [fn (Blueprint $table) => $table->text('title')->change(), 'type changes'];
        yield 'new default' => [fn (Blueprint $table) => $table->string('title')->default('x')->change(), 'may only make the column nullable'];
        yield 'removing a default' => [fn (Blueprint $table) => $table->boolean('active')->change(), 'default'];
        yield 'collation reset' => [fn (Blueprint $table) => $table->string('legacy_code', 300)->nullable()->change(), 'collation'];
        yield 'unknown column' => [fn (Blueprint $table) => $table->string('missing')->nullable()->change(), 'not in the current schema'];
        yield 'drop a unique index' => [fn (Blueprint $table) => $table->dropUnique(['code']), 'unique or primary'];
        yield 'drop the primary key' => [fn (Blueprint $table) => $table->dropPrimary(), 'destructive clause'];
        yield 'drop a foreign key' => [fn (Blueprint $table) => $table->dropForeign(['owner_id']), 'destructive clause'];
        yield 'drop an unknown index' => [fn (Blueprint $table) => $table->dropIndex('ft_missing_index'), 'not in the current schema'];
        yield 'drop a column' => [fn (Blueprint $table) => $table->dropColumn('note'), 'destructive clause'];
        yield 'rename a column' => [fn (Blueprint $table) => $table->renameColumn('note', 'remark'), 'destructive clause'];
    }

    /**
     * @param  Closure(Blueprint): mixed  $change
     */
    #[DataProvider('destructiveChanges')]
    public function test_narrowing_or_removing_changes_are_destructive(Closure $change, string $reason): void
    {
        $reasons = array_map(fn (string $statement): ?string => $this->classifier()->destructiveReason($statement), $this->statements($change));

        $this->assertStringContainsString($reason, implode(' | ', array_filter($reasons)));
    }

    public function test_online_statements_are_classified_like_plain_ones(): void
    {
        $allowed = OnlineSchema::statements(DB::connection(), self::TABLE, fn (Blueprint $table) => $table->string('title')->nullable()->change(), OnlineAlgorithm::Inplace);
        $refused = OnlineSchema::statements(DB::connection(), self::TABLE, fn (Blueprint $table) => $table->string('title', 50)->change(), OnlineAlgorithm::Inplace);

        $this->assertNull($this->classifier()->destructiveReason($allowed[0]));
        $this->assertNotNull($this->classifier()->destructiveReason($refused[0]));
    }

    public function test_a_narrowing_change_in_an_expand_migration_is_refused_by_ft_migrate(): void
    {
        $directory = storage_path('framework/testing/classifier-'.Str::random(8));
        File::ensureDirectoryExists($directory);
        $this->app->make('migrator')->path($directory);
        File::put("{$directory}/2099_03_01_000000_narrow_title.php", "<?php\n\nuse Illuminate\\Database\\Migrations\\Migration;\nuse Illuminate\\Support\\Facades\\Schema;\n\nreturn new class extends Migration\n{\n    public function up(): void\n    {\n        Schema::table('".self::TABLE."', fn (\$table) => \$table->string('title', 20)->change());\n    }\n};\n");

        try {
            $this->artisan('ft:migrate', ['--check' => true])
                ->expectsOutputToContain('varchar shrinks')
                ->assertExitCode(DeployMigrate::REFUSED);
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function test_clauses_are_split_outside_parentheses_and_quotes(): void
    {
        $this->assertSame(
            ['modify `price` decimal(10, 2) null', "add `label` varchar(20) default 'a, b'"],
            SchemaChangeClassifier::clauses("modify `price` decimal(10, 2) null, add `label` varchar(20) default 'a, b'"),
        );
    }

    /**
     * @param  Closure(Blueprint): mixed  $change
     * @return list<string>
     */
    private function statements(Closure $change): array
    {
        return array_map(strval(...), (new Blueprint(DB::connection(), self::TABLE, $change))->toSql());
    }

    private function classifier(): SchemaChangeClassifier
    {
        return $this->app->make(SchemaChangeClassifier::class);
    }
}
