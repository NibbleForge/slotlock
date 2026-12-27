<?php

use Tests\TestCase;

it('reports app, mongodb and redis status', function () {
    /** @var TestCase $this */
    $this->get('/health')
        ->assertOk()
        ->assertJson(['app' => 'ok', 'mongodb' => 'ok', 'redis' => 'ok']);
});

it('health response contains only status values', function () {
    /** @var TestCase $this */
    $data = $this->get('/health')->json();

    expect(array_keys($data))->toBe(['app', 'mongodb', 'redis']);

    foreach ($data as $value) {
        expect($value)->toBeIn(['ok', 'down']);
    }
});
