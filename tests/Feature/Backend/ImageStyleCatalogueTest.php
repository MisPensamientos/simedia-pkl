<?php

use App\Enums\ImageStyle;
use App\Models\User;
use App\Services\ImageGeneration\ImageStyleProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('every style has a complete prompt profile', function () {
    $profiles = app(ImageStyleProfile::class);

    foreach (ImageStyle::cases() as $style) {
        $profile = $profiles->for($style);

        expect(array_keys($profile))->toBe(['style', 'palette', 'lighting', 'texture']);

        foreach ($profile as $key => $value) {
            expect(trim($value))->not->toBe('', "{$style->value} has an empty {$key}");
        }
    }
});

test('the catalogue carries a label, a family and a description for every style', function () {
    $options = ImageStyle::options();

    expect($options)->toHaveCount(16);

    foreach ($options as $option) {
        expect(array_keys($option))->toBe(['value', 'label', 'group', 'description'])
            ->and(trim($option['label']))->not->toBe('')
            ->and(trim($option['description']))->not->toBe('')
            ->and(in_array($option['group'], ['Photographic', 'Cinematic', 'Illustrated', 'Stylised'], true))->toBeTrue();
    }

    // Four families of four keep the picker readable.
    expect(array_count_values(array_column($options, 'group')))
        ->toMatchArray(['Photographic' => 4, 'Cinematic' => 4, 'Illustrated' => 4, 'Stylised' => 4]);
});

test('the endpoint serves the catalogue to the picker', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->getJson('/api/v1/image-styles')->assertOk();

    $response->assertJsonCount(16, 'data')
        ->assertJsonPath('data.0.value', 'photo')
        ->assertJsonPath('data.0.label', 'Photo')
        ->assertJsonStructure(['data' => [['value', 'label', 'group', 'description']]]);
});

test('the catalogue is closed to guests', function () {
    $this->getJson('/api/v1/image-styles')->assertUnauthorized();
});
