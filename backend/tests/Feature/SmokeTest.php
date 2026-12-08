<?php

it('responds to the health check', function () {
    $this->get('/')
        ->assertOk()
        ->assertJson(['status' => 'ok']);
});

it('serves the admin login page in Arabic', function () {
    $this->get('/admin/login')
        ->assertOk()
        ->assertSee('dir="rtl"', false);
});
