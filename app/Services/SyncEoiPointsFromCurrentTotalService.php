<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\ClientEoiReference;
use App\Models\ClientExperience;
use App\Models\ClientQualification;
use App\Models\ClientSpouseDetail;
use App\Models\ClientTestScore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SyncEoiPointsFromCurrentTotalService
{
    public function __construct(
        private PointsService $pointsService,
        private EoiVerificationFingerprintService $fingerprint,
    ) {}

    /**
     * @return array{status: string, eoi_id: int, from: mixed, to: int|null, subclass: string|null, reason: string|null}
     */
    public function sync(ClientEoiReference $eoi, bool $dryRun = false): array
    {
        $eoiId = (int) $eoi->id;
        $client = $eoi->client;

        if (! $client instanceof Admin) {
            return $this->result('skipped', $eoiId, $eoi->EOI_point, null, null, 'Client not found');
        }

        $subclass = $this->primarySubclass($eoi);
        if ($subclass === null) {
            return $this->result('skipped', $eoiId, $eoi->EOI_point, null, null, 'No subclass recorded');
        }

        try {
            $this->loadPointsRelations($client);
            $calculated = $this->pointsService->compute($client, $subclass, 6);
            $total = (int) ($calculated['total'] ?? 0);
        } catch (\Throwable $e) {
            Log::warning('EOI points sync calculation failed', [
                'eoi_id' => $eoiId,
                'client_id' => $client->id,
                'error' => $e->getMessage(),
            ]);

            return $this->result('failed', $eoiId, $eoi->EOI_point, null, $subclass, 'Points calculation failed');
        }

        if ($this->recordedMatches($eoi->EOI_point, $total)) {
            return $this->result('unchanged', $eoiId, $eoi->EOI_point, $total, $subclass, null);
        }

        if ($dryRun) {
            return $this->result('would_update', $eoiId, $eoi->EOI_point, $total, $subclass, null);
        }

        $from = $eoi->EOI_point;

        DB::table('client_eoi_references')
            ->where('id', $eoiId)
            ->update(['EOI_point' => $total]);

        $eoi->EOI_point = $total;
        $this->refreshStoredVerificationHash($client, $eoi);

        return $this->result('updated', $eoiId, $from, $total, $subclass, null);
    }

    public function primarySubclass(ClientEoiReference $eoi): ?string
    {
        $subclasses = $eoi->eoi_subclasses;
        if (is_array($subclasses) && $subclasses !== []) {
            $first = trim((string) $subclasses[0]);

            return $first !== '' ? $first : null;
        }

        $legacy = trim((string) ($eoi->EOI_subclass ?? ''));

        return $legacy !== '' ? $legacy : null;
    }

    protected function loadPointsRelations(Admin $client): void
    {
        $client->testScores = ClientTestScore::query()->where('client_id', $client->id)->get();
        $client->qualifications = ClientQualification::query()
            ->where('client_id', $client->id)
            ->orderByRaw('finish_date DESC NULLS LAST')
            ->get();
        $client->experiences = ClientExperience::query()
            ->where('client_id', $client->id)
            ->orderedForDisplay()
            ->get();
        $client->partner = ClientSpouseDetail::query()->where('client_id', $client->id)->first();

        if (! $client->relationLoaded('occupations')) {
            $client->load('occupations');
        }
    }

    protected function recordedMatches(mixed $recorded, int $total): bool
    {
        if ($recorded === null || $recorded === '') {
            return false;
        }

        return (int) $recorded === $total;
    }

    protected function refreshStoredVerificationHash(Admin $client, ClientEoiReference $eoi): void
    {
        if (! $this->fingerprint->hashColumnExists() || blank($eoi->verification_hash)) {
            return;
        }

        $this->loadPointsRelations($client);

        DB::table('client_eoi_references')
            ->where('id', $eoi->id)
            ->update(['verification_hash' => $this->fingerprint->hashFor($client, $eoi)]);
    }

    /**
     * @return array{status: string, eoi_id: int, from: mixed, to: int|null, subclass: string|null, reason: string|null}
     */
    protected function result(
        string $status,
        int $eoiId,
        mixed $from,
        ?int $to,
        ?string $subclass,
        ?string $reason,
    ): array {
        return [
            'status' => $status,
            'eoi_id' => $eoiId,
            'from' => $from,
            'to' => $to,
            'subclass' => $subclass,
            'reason' => $reason,
        ];
    }
}
