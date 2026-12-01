<?php

beforeEach(function () {
    $this->evento = mkEvento(mkUser('admin'));
    $this->url = route('evento.publico.show', $this->evento->slug);
});

it('mostra o mapa do OpenStreetMap com o marcador no local do evento', function () {
    $this->evento->update(['latitude' => '-1,9183', 'longitude' => '-55.5186']);

    $this->get($this->url)->assertOk()
        ->assertSee('https://www.openstreetmap.org/export/embed.html?bbox=-55.521600%2C-1.920300%2C-55.515600%2C-1.916300&layer=mapnik&marker=-1.918300%2C-55.518600', false)
        ->assertSee('Abrir mapa maior')->assertSee('referrerpolicy="strict-origin-when-cross-origin"', false);
});

it('sem coordenadas válidas fica só o nome do local', function () {
    foreach ([[null, null], ['0', '0'], ['999', '10']] as [$lat, $lng]) {
        $this->evento->update(['latitude' => $lat, 'longitude' => $lng]);
        $this->get($this->url)->assertOk()->assertSee('id="local"', false)->assertDontSee('openstreetmap.org', false);
    }
});
