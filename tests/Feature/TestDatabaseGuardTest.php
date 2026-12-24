<?php

it('uses a test database', function () {
    $db = (string) getenv('MONGODB_DATABASE');
    expect($db)->toEndWith('_test');
});