<?php

namespace Tests\Feature\Operator;

use App\Models\ExternalWriteAction;
use App\Services\Work\FlowFeed;
use Tests\TestCase;

/** A finished write is named by what it touched, not by its own kind twice. */
final class DoneLineSubjectTest extends TestCase
{
    public function test_a_post_date_write_is_named_by_the_article(): void
    {
        $write = new ExternalWriteAction(['action' => ExternalWriteAction::ACTION_POST_DATE, 'request_payload' => ['label' => 'Çene ağrısı neden olur', 'posts' => [12]]]);
        $this->assertSame('Çene ağrısı neden olur', FlowFeed::writeSubject($write));

        $bare = new ExternalWriteAction(['action' => ExternalWriteAction::ACTION_POST_DATE, 'request_payload' => []]);
        $this->assertSame('Yazı tarihi', FlowFeed::writeSubject($bare));
    }
}
