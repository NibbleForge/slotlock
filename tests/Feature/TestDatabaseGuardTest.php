<?php

it('uses a test database', function () {
    $db = config('database.connections.mongodb.database');
    expect($db)->toEndWith('_test');
});
