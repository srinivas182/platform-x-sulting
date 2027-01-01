<?php

namespace App\Modules\Health;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/** Puts the company's own content, customers, work, money and files in one zip, in formats any system can read. */
class Export implements ShouldQueue
{
    use Queueable;

    public int $timeout = 1800;

    public int $tries = 1;

    public const array GROUPS = [
        'content' => ['pages', 'page_versions', 'articles', 'services', 'sectors', 'partners', 'checks', 'check_versions', 'share_cards', 'campaigns', 'workflows', 'ready_answers', 'proposal_templates', 'engagement_templates'],
        'customers' => ['companies', 'people', 'permission_events', 'leads', 'activities', 'enquiries', 'check_results', 'bookings'],
        'work' => ['engagements', 'engagement_members', 'engagement_items', 'engagement_papers', 'engagement_values', 'engagement_messages', 'engagement_feedback', 'work_costs'],
        'money' => ['proposals', 'proposal_comments', 'invoices', 'payments', 'credit_notes', 'accounting_entries', 'referrals', 'agents', 'commissions', 'payouts', 'payout_items'],
        'control' => ['setting_values', 'audit_entries'],
    ];

    /** Keys to other systems and links that would open a private page are left out. */
    private const array SKIP = ['token', 'token_hash', 'password', 'remember_token', 'calendar_url', 'meet_url', 'account_key', 'ip', 'bank'];

    private const array FILES = ['engagements', 'leads', 'agents', 'payments', 'proofs', 'proposals', 'signed'];

    public function handle(): void
    {
        $disk = Storage::disk('local');
        $disk->makeDirectory('exports');
        $disk->delete($disk->files('exports'));
        $name = 'exports/'.now()->format('Y-m-d').'-'.Str::lower(Str::random(24)).'.zip';
        $zip = new ZipArchive;
        if ($zip->open($disk->path("{$name}.part"), ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('The export file cannot be made.');
        }
        $temp = [];
        foreach (self::GROUPS as $group => $tables) {
            foreach ($tables as $t) {
                $temp[] = $path = (string) tempnam(sys_get_temp_dir(), 'xs');
                $this->table($t, $path);
                $zip->addFile($path, "{$group}/{$t}.csv");
            }
        }
        foreach (self::FILES as $folder) {
            foreach ($disk->allFiles($folder) as $f) {
                $zip->addFile($disk->path($f), "files/{$f}");
            }
        }
        $zip->addFromString('read-me.txt', "Each CSV file is one list. The first row names the columns. Times are in UTC, and amounts ending in _cents are in cents.\nPasswords, keys, private links and bank account numbers are not included.\n");
        $zip->close();
        array_map(unlink(...), $temp);
        $disk->move("{$name}.part", $name);
    }

    private function table(string $t, string $path): void
    {
        $columns = array_values(array_diff(DB::getSchemaBuilder()->getColumnListing($t), self::SKIP));
        $out = fopen($path, 'w');
        if ($out === false) {
            throw new RuntimeException('The export file cannot be made.');
        }
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, $columns, escape: '');
        foreach (DB::table($t)->select($columns)->orderBy('id')->lazy(500) as $row) {
            fputcsv($out, array_map(fn (mixed $v): string => is_bool($v) ? ($v ? 'yes' : 'no') : (preg_match('/^[=+\-@\t\r]/', (string) $v) && ! is_numeric($v) ? "'{$v}" : (string) $v), (array) $row), escape: '');
        }
        fclose($out);
    }

    public static function ready(): ?string
    {
        foreach (Storage::disk('local')->files('exports') as $f) {
            if (str_ends_with($f, '.zip')) {
                return $f;
            }
        }

        return null;
    }
}
