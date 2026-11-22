<?php

namespace App\Enums;

/**
 * Image style choices the wizard offers, sent back as `image_style`.
 *
 * Four families, four styles each: enough range for a newsroom to tell a photo from an
 * illustration at a glance, few enough that every card differs from its neighbours. The labels and
 * descriptions travel to the picker through `options()`, so adding a style never needs a frontend
 * change.
 */
enum ImageStyle: string
{
    case Photo = 'photo';
    case Reportage = 'reportage';
    case Editorial = 'editorial';
    case Realistic = 'realistic';

    case Cinematic = 'cinematic';
    case FilmNoir = 'film-noir';
    case TealOrange = 'teal-orange';
    case GoldenHour = 'golden-hour';

    case Anime = 'anime';
    case ComicInk = 'comic-ink';
    case Watercolor = 'watercolor';
    case Digital = 'digital';

    case ThreeD = '3d';
    case Cyberpunk = 'cyberpunk';
    case Fantasy = 'fantasy';
    case MinistryPoster = 'ministry-poster';

    public function label(): string
    {
        return match ($this) {
            self::Photo => 'Photo',
            self::Reportage => 'Reportage',
            self::Editorial => 'Editorial',
            self::Realistic => 'Realistic',
            self::Cinematic => 'Cinematic',
            self::FilmNoir => 'Film noir',
            self::TealOrange => 'Teal and orange',
            self::GoldenHour => 'Golden hour',
            self::Anime => 'Anime',
            self::ComicInk => 'Comic ink',
            self::Watercolor => 'Watercolour',
            self::Digital => 'Digital paint',
            self::ThreeD => '3D render',
            self::Cyberpunk => 'Cyberpunk',
            self::Fantasy => 'Fantasy',
            self::MinistryPoster => 'Poster',
        };
    }

    public function group(): string
    {
        return match ($this) {
            self::Photo, self::Reportage, self::Editorial, self::Realistic => 'Photographic',
            self::Cinematic, self::FilmNoir, self::TealOrange, self::GoldenHour => 'Cinematic',
            self::Anime, self::ComicInk, self::Watercolor, self::Digital => 'Illustrated',
            self::ThreeD, self::Cyberpunk, self::Fantasy, self::MinistryPoster => 'Stylised',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Photo => 'Documentary photograph, natural light.',
            self::Reportage => 'Press photograph, wide angle, unposed.',
            self::Editorial => 'Magazine photograph, clean and composed.',
            self::Realistic => 'Neutral photograph, true to life.',
            self::Cinematic => 'Film still, deep contrast, practical light.',
            self::FilmNoir => 'Black and white, hard light, deep shadow.',
            self::TealOrange => 'Blockbuster look, cool shadows, warm skin.',
            self::GoldenHour => 'Low sun, long shadows, warm haze.',
            self::Anime => 'Cel shading, clean linework.',
            self::ComicInk => 'Inked lines, halftone shading, panels.',
            self::Watercolor => 'Soft washes, paper texture, loose edges.',
            self::Digital => 'Painterly brushwork, rich colour.',
            self::ThreeD => 'Studio render, matte materials.',
            self::Cyberpunk => 'Neon city, wet reflections, haze.',
            self::Fantasy => 'Painterly haze, god rays, earth tones.',
            self::MinistryPoster => 'Government poster, flat shapes, room for type.',
        };
    }

    /**
     * The catalogue the picker renders, in display order.
     *
     * @return list<array{value: string, label: string, group: string, description: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $style): array => [
                'value' => $style->value,
                'label' => $style->label(),
                'group' => $style->group(),
                'description' => $style->description(),
            ],
            self::cases(),
        );
    }
}
