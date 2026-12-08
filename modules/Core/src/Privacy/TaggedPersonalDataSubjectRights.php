<?php

declare(strict_types=1);

namespace FountainTrade\Core\Privacy;

use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Privacy\ErasureOutcome;
use FountainTrade\Core\Contracts\Privacy\PersonalDataAccess;
use FountainTrade\Core\Contracts\Privacy\PersonalDataAccessKind;
use FountainTrade\Core\Contracts\Privacy\PersonalDataAccessLog;
use FountainTrade\Core\Contracts\Privacy\PersonalDataEraser;
use FountainTrade\Core\Contracts\Privacy\PersonalDataExport;
use FountainTrade\Core\Contracts\Privacy\PersonalDataSource;
use FountainTrade\Core\Contracts\Privacy\PersonalDataSubject;
use FountainTrade\Core\Contracts\Privacy\PersonalDataSubjectRights;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final readonly class TaggedPersonalDataSubjectRights implements PersonalDataSubjectRights
{
    public const string PURPOSE = 'data_subject_request';

    public function __construct(
        private Container $container,
        private PersonalDataAccessLog $accessLog,
        private AuditLog $audit,
        private TenantContext $tenant,
        private AuthFactory $auth,
    ) {}

    public function supports(string $subjectType): bool
    {
        foreach ($this->sources() as $source) {
            if ($source->supports($subjectType)) {
                return true;
            }
        }

        return false;
    }

    public function subjectExists(PersonalDataSubject $subject): bool
    {
        $this->assertCurrentTenant($subject);

        foreach ($this->sources() as $source) {
            if ($source->supports($subject->type) && $source->exists($subject)) {
                return true;
            }
        }

        return false;
    }

    public function export(PersonalDataSubject $subject, ?int $requestId = null): array
    {
        $this->assertCurrentTenant($subject);

        $exports = [];

        foreach ($this->sources() as $source) {
            if ($source->supports($subject->type)) {
                $exports[] = $source->collect($subject);
            }
        }

        $this->accessLog->record(new PersonalDataAccess(
            kind: PersonalDataAccessKind::Exported,
            subjectType: $subject->type,
            subjectId: $subject->id,
            count: array_sum(array_map(static fn (PersonalDataExport $export): int => count($export->records), $exports)),
            purpose: self::PURPOSE,
            fields: array_map(static fn (PersonalDataExport $export): string => $export->source, $exports),
            tenantId: $subject->tenantId,
        ));

        return $exports;
    }

    public function erase(PersonalDataSubject $subject, ?int $requestId = null): array
    {
        $this->assertCurrentTenant($subject);

        $erasers = array_values(array_filter(
            $this->erasers(),
            static fn (PersonalDataEraser $eraser): bool => $eraser->supports($subject->type),
        ));

        usort($erasers, static fn (PersonalDataEraser $left, PersonalDataEraser $right): int => $left->priority() <=> $right->priority());

        $outcomes = DB::transaction(static function () use ($erasers, $subject): array {
            $outcomes = [];

            foreach ($erasers as $eraser) {
                $outcomes[] = $eraser->erase($subject);
            }

            return $outcomes;
        });

        $actorId = $this->auth->guard()->id();

        $this->audit->record(new AuditEntry(
            action: 'privacy.erased',
            tenantId: $subject->tenantId,
            actorId: is_numeric($actorId) ? (int) $actorId : null,
            actorType: is_numeric($actorId) ? 'user' : 'system',
            subjectType: $subject->type,
            subjectId: $subject->id,
            context: [
                'request_id' => $requestId,
                'outcomes' => array_map(static fn (ErasureOutcome $outcome): array => $outcome->toArray(), $outcomes),
            ],
        ));

        return $outcomes;
    }

    /**
     * @return list<PersonalDataSource>
     */
    private function sources(): array
    {
        return array_values(array_filter(
            iterator_to_array($this->container->tagged(PersonalDataSource::TAG), false),
            static fn (mixed $source): bool => $source instanceof PersonalDataSource,
        ));
    }

    /**
     * @return list<PersonalDataEraser>
     */
    private function erasers(): array
    {
        return array_values(array_filter(
            iterator_to_array($this->container->tagged(PersonalDataEraser::TAG), false),
            static fn (mixed $eraser): bool => $eraser instanceof PersonalDataEraser,
        ));
    }

    private function assertCurrentTenant(PersonalDataSubject $subject): void
    {
        if ($this->tenant->currentTenantId() !== (string) $subject->tenantId) {
            throw new InvalidArgumentException('The data subject belongs to a different tenant.');
        }
    }
}
