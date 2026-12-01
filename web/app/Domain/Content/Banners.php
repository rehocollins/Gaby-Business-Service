<?php

namespace App\Domain\Content;

use App\Domain\Catalog\CatalogRefused;
use App\Domain\Catalog\ImageRewriter;
use App\Domain\Staff\Ability;
use App\Domain\Staff\AuditLog;
use App\Domain\Staff\StaffGuard;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Les bannières de l'accueil (docs/administration.md). Sans bannière à montrer, la section disparaît. */
final class Banners
{
    public const MAX = 10;

    public function __construct(private readonly ImageRewriter $rewriter) {}

    /** @return Collection<int, object> celles à montrer aujourd'hui (heure du Cameroun) */
    public function visible(): Collection
    {
        $today = now('Africa/Douala')->format('Y-m-d');

        return DB::table('banners')->where('active', true)
            ->where(fn ($q) => $q->whereNull('starts_on')->orWhere('starts_on', '<=', $today))
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $today))
            ->orderBy('position')->orderBy('id')->get()->each(fn (object $b) => $b->url = $this->url($b->image_path));
    }

    public function url(string $path): string
    {
        return Storage::disk((string) config('shop.photos.disk'))->url($path);
    }

    /** @param  array{alt: string, title: string, link: string, position: ?int, starts_on: string, ends_on: string}  $input */
    public function create(int $actorId, UploadedFile $image, array $input): void
    {
        $alt = trim($input['alt']);
        $title = trim($input['title']);
        $link = trim($input['link']);
        if ($alt === '' || mb_strlen($alt) > 150 || mb_strlen($title) > 100) {
            throw new CatalogRefused('Décrivez l’image (150 caractères au plus) ; titre de 100 caractères au plus.', 'alt');
        }
        // Une page de la boutique seulement : une bannière ne peut pas envoyer les clients ailleurs.
        if ($link !== '' && (mb_strlen($link) > 255 || preg_match('#\A/(?![/\\\\])[A-Za-z0-9\-._~/?=&%]*\z#', $link) !== 1)) {
            throw new CatalogRefused('Lien : une adresse de la boutique qui commence par « / », par exemple /categorie/epices.', 'link');
        }
        foreach (['starts_on', 'ends_on'] as $field) {
            $date = $input[$field];
            $parsed = $date === '' ? null : \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
            if ($date !== '' && (! $parsed || $parsed->format('Y-m-d') !== $date)) {
                throw new CatalogRefused('Date non valide.', $field);
            }
        }
        if ($input['starts_on'] !== '' && $input['ends_on'] !== '' && $input['ends_on'] < $input['starts_on']) {
            throw new CatalogRefused('La date de fin doit venir après la date de début.', 'ends_on');
        }
        $files = $this->rewriter->rewrite($image, 'image', (int) config('shop.category_images.large'), (int) config('shop.category_images.thumb'));
        $path = 'bannieres/'.Str::random(40).'.webp';

        DB::transaction(function () use ($actorId, $input, $alt, $title, $link, $files, $path) {
            StaffGuard::authorize($actorId, Ability::ManagePages);
            if (DB::table('banners')->lockForUpdate()->count() >= self::MAX) {
                throw new CatalogRefused(__(':n bannières au plus : retirez-en une.', ['n' => self::MAX]), 'image');
            }
            if (! Storage::disk((string) config('shop.photos.disk'))->put($path, $files['large'])) {
                throw new CatalogRefused('L’image n’a pas pu être enregistrée. Réessayez.', 'image');
            }
            $id = DB::table('banners')->insertGetId([
                'image_path' => $path, 'alt' => $alt, 'title' => $title ?: null, 'link' => $link ?: null,
                'position' => max(0, min(1000, $input['position'] ?? 0)), 'starts_on' => $input['starts_on'] ?: null,
                'ends_on' => $input['ends_on'] ?: null, 'created_at' => now(), 'updated_at' => now(),
            ]);
            AuditLog::record($actorId, 'banner_created', 'banner', $id, null, ['alt' => $alt]);
        });
    }

    public function setActive(int $actorId, int $id, bool $active): void
    {
        DB::transaction(function () use ($actorId, $id, $active) {
            StaffGuard::authorize($actorId, Ability::ManagePages);
            if (DB::table('banners')->where('id', $id)->update(['active' => $active, 'updated_at' => now()]) > 0) {
                AuditLog::record($actorId, $active ? 'banner_shown' : 'banner_hidden', 'banner', $id);
            }
        });
    }

    public function delete(int $actorId, int $id): void
    {
        $path = DB::transaction(function () use ($actorId, $id) {
            StaffGuard::authorize($actorId, Ability::ManagePages);
            $banner = DB::table('banners')->where('id', $id)->lockForUpdate()->first();
            if ($banner !== null) {
                DB::table('banners')->where('id', $id)->delete();
                AuditLog::record($actorId, 'banner_deleted', 'banner', $id, ['alt' => $banner->alt]);
            }

            return $banner?->image_path;
        });
        if ($path !== null) {
            Storage::disk((string) config('shop.photos.disk'))->delete($path);
        }
    }
}
