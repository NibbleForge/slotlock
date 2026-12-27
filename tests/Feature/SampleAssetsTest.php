<?php

it('renders the asset sample page', function () {
    /** @var \Tests\TestCase $this */
    $this->get('/sample')
        ->assertOk()
        ->assertSee('Tailwind works')
        ->assertSee('x-data');
});
