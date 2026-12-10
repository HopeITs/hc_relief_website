<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ViewDirectivesTest extends TestCase
{
    /** Blade does not compile @js inside an <x-…> attribute: it reaches the browser as text and breaks the Alpine handler. */
    public function test_no_view_sends_an_uncompiled_script_directive_to_the_browser(): void
    {
        foreach (File::allFiles(resource_path('views')) as $view) {
            $this->assertDoesNotMatchRegularExpression('/@(js|json)\(/', Blade::compileString($view->getContents()), $view->getRelativePathname());
        }
    }
}
