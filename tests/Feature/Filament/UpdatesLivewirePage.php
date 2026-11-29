<?php

namespace Tests\Feature\Filament;

use Dom\HTMLDocument;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;

trait UpdatesLivewirePage
{
    private function updatePage(TestResponse $page, string $component, array $updates, ?string $method = null): TestResponse
    {
        $document = HTMLDocument::createFromString($page->getContent(), LIBXML_NOERROR);

        foreach ($document->querySelectorAll('[wire\\:snapshot]') as $element) {
            $snapshot = $element->getAttribute('wire:snapshot');
            $name = json_decode($snapshot, true, flags: JSON_THROW_ON_ERROR)['memo']['name'];

            if (Livewire::new($name) instanceof $component) {
                return $this->postJson(Livewire::getUpdateUri(), [
                    'components' => [[
                        'snapshot' => $snapshot,
                        'updates' => $updates,
                        'calls' => $method === null ? [] : [['path' => '', 'method' => $method, 'params' => []]],
                    ]],
                ], ['X-Livewire' => 'true']);
            }
        }

        self::fail('Componente Livewire ausente: '.$component);
    }
}
