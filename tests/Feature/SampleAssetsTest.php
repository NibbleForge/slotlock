<?php

it('renders the asset sample page', function () {
    $this->get('/sample')
        ->assertOk()
        ->assertSee('Tailwind works')
        ->assertSee('x-data');
});
