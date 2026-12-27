<?php

use Tests\TestCase;

it('renders the asset sample page', function () {
    /** @var TestCase $this */
    $this->get('/sample')
        ->assertOk()
        ->assertSee('Tailwind works')
        ->assertSee('x-data');
});
