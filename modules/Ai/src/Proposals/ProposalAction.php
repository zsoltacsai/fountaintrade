<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Proposals;

use App\Models\User;
use FountainTrade\Ai\Models\ActionProposal;

interface ProposalAction
{
    public static function type(): string;

    public function permission(): string;

    public function module(): string;

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     *
     * @throws InvalidProposal
     */
    public function normalise(array $payload): array;

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, scalar|null>
     */
    public function preview(array $payload): array;

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws ProposalCannotRun
     */
    public function execute(ActionProposal $proposal, array $payload, User $approver): ?int;
}
