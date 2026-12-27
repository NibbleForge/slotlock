<?php

it('reports app, mongodb and redis status', function () {
    $this->get('/health')
        ->assertOk()
        ->assertJson(['app' => 'ok', 'mongodb' => 'ok', 'redis' => 'ok']);
});

it('health response contains only status values', function () {
    $data = $this->get('/health')->json();

    expect(array_keys($data))->toBe(['app', 'mongodb', 'redis']);

    foreach ($data as $value) {
        expect($value)->toBeIn(['ok', 'down']);
    }
});
