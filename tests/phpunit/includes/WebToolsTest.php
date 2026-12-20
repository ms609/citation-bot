<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/testBaseClass.php';

final class WebToolsTest extends testBaseClass {
    public function testPageContainingZeroIsReportedAsUnchanged(): void {
        if (!function_exists('uopz_set_return')) {
            $this->markTestSkipped('uopz is required to stub MediaWiki');
        }

        $details = (object) [
            'query' => (object) [
                'pages' => [(object) ['title' => 'Zero', 'touched' => '2020-01-01T00:00:00Z', 'lastrevid' => 123]],
            ],
        ];
        $phases = [];
        $warnings = [];
        /** @psalm-suppress UnusedFunctionCall */
        uopz_set_return(WikipediaBot::class, 'read_details', $details);
        /** @psalm-suppress UnusedFunctionCall */
        uopz_set_return(WikipediaBot::class, 'get_a_page', '0');
        /** @psalm-suppress UnusedFunctionCall */
        uopz_set_return('report_phase', static function (string $message) use (&$phases): void {
            $phases[] = $message;
        }, true);
        /** @psalm-suppress UnusedFunctionCall */
        uopz_set_return('report_warning', static function (string $message) use (&$warnings): void {
            $warnings[] = $message;
        }, true);
        ob_start();
        try {
            edit_a_list_of_pages(['Zero'], new WikipediaBot(), 'Fixture');
        } finally {
            ob_end_clean();
            /** @psalm-suppress UnusedFunctionCall */
            uopz_unset_return('report_warning');
            /** @psalm-suppress UnusedFunctionCall */
            uopz_unset_return('report_phase');
            /** @psalm-suppress UnusedFunctionCall */
            uopz_unset_return(WikipediaBot::class, 'get_a_page');
            /** @psalm-suppress UnusedFunctionCall */
            uopz_unset_return(WikipediaBot::class, 'read_details');
        }

        $this->assertStringContainsString('No changes required.', implode("\n", $phases));
        $this->assertStringNotContainsString('Blank page.', implode("\n", $phases));
        $this->assertStringNotContainsString('No text retrieved.', implode("\n", $warnings));
    }

    public function testBatchCountsNoChangeFailedWritesAndEditConflicts(): void {
        if (!function_exists('uopz_set_return')) {
            $this->markTestSkipped('uopz is required to stub MediaWiki');
        }

        $title = '';
        $written = [];
        /** @psalm-suppress UnusedFunctionCall */
        uopz_set_return(Page::class, 'get_text_from', static function (string $page) use (&$title): bool {
            $title = $page;
            if ($page === 'Read failure') {
                throw new RuntimeException('fixture read failure');
            }
            return true;
        }, true);
        /** @psalm-suppress UnusedFunctionCall */
        uopz_set_return(Page::class, 'expand_text', static function () use (&$title): bool {
            return $title !== 'No changes';
        }, true);
        /** @psalm-suppress UnusedFunctionCall */
        uopz_set_return(Page::class, 'write', static function () use (&$title, &$written): bool {
            $written[] = $title;
            return $title !== 'Rejected write';
        }, true);
        /** @psalm-suppress UnusedFunctionCall */
        uopz_set_return(WikipediaBot::class, 'last_write_was_skipped', static function () use (&$title): bool {
            return $title === 'Edit conflict';
        }, true);
        /** @psalm-suppress UnusedFunctionCall */
        uopz_set_return(WikipediaBot::class, 'last_written_revision', 123);
        $result_urls = new ArrayObject();
        uopz_set_hook('html_echo', static function (string $html, string $plain = '') use ($result_urls): void {
            if (str_contains($html, '>history</a>')) {
                $result_urls->append(mb_trim($plain));
            }
        });
        try {
            ob_start();
            edit_a_list_of_pages(
                ['Read failure', 'Rejected write', 'No changes', 'Edit conflict', 'Edited page'],
                new WikipediaBot(),
                'Fixture'
            );
            $body = (string) ob_get_contents();
        } finally {
            ob_end_clean();
            /** @psalm-suppress UnusedFunctionCall */
            uopz_unset_hook('html_echo');
            /** @psalm-suppress UnusedFunctionCall */
            uopz_unset_return(WikipediaBot::class, 'last_written_revision');
            /** @psalm-suppress UnusedFunctionCall */
            uopz_unset_return(WikipediaBot::class, 'last_write_was_skipped');
            /** @psalm-suppress UnusedFunctionCall */
            uopz_unset_return(Page::class, 'write');
            /** @psalm-suppress UnusedFunctionCall */
            uopz_unset_return(Page::class, 'expand_text');
            /** @psalm-suppress UnusedFunctionCall */
            uopz_unset_return(Page::class, 'get_text_from');
        }
        $this->assertSame(
            [...array_fill(0, MAX_TRIES + 1, 'Rejected write'), 'Edit conflict', 'Edited page'],
            $written
        );
        $this->assertStringContainsString('1 changed, 2 unchanged, 2 failed', $body);
        $this->assertStringContainsString('Pages skipped due to edit conflict', $body);
        $this->assertStringContainsString('* Edit conflict', $body);
        $this->assertSame([WIKI_ROOT . '?title=Edited+page&diff=prev&oldid=123'], $result_urls->getArrayCopy());
    }

    public function testPageExceptionBoundaryReturnsOperationResult(): void {
        $this->assertTrue(
            run_page_with_exception_boundary('test page', static fn (): bool => true)
        );
        $this->assertFalse(
            run_page_with_exception_boundary('test page', static fn (): bool => false)
        );
    }

    public function testPageExceptionBoundaryPreservesNullResult(): void {
        $this->assertNull(
            run_page_with_exception_boundary('test page', static fn (): ?bool => null)
        );
    }

    public function testPageExceptionBoundaryCatchesValueError(): void {
        $result = run_page_with_exception_boundary(
            'bad page',
            static function (): bool {
                throw new ValueError('malformed external data');
            }
        );

        $this->assertNull($result);
    }

    public function testNegativeRetryCountIsClampedToSingleAttempt(): void {
        $calls = 0;
        $result = run_write_with_retries(
            static function () use (&$calls): bool {
                ++$calls;
                return false;
            },
            -10
        );

        $this->assertFalse($result);
        $this->assertSame(1, $calls);
    }

    public function testWriteRetriesCanSucceedOnFinalRetry(): void {
        $calls = 0;
        $result = run_write_with_retries(
            static function () use (&$calls): bool {
                ++$calls;
                return $calls === 3;
            },
            2
        );

        $this->assertTrue($result);
        $this->assertSame(3, $calls);
    }

    public function testWriteRetriesStopAfterConfiguredRetries(): void {
        $calls = 0;
        $result = run_write_with_retries(
            static function () use (&$calls): bool {
                ++$calls;
                return false;
            },
            2
        );

        $this->assertFalse($result);
        $this->assertSame(3, $calls);
    }

    public function testWriteRetriesStopImmediatelyOnSuccess(): void {
        $calls = 0;
        $result = run_write_with_retries(
            static function () use (&$calls): bool {
                ++$calls;
                return true;
            },
            2
        );

        $this->assertTrue($result);
        $this->assertSame(1, $calls);
    }

    public function testCategoryScopeWinsOverWebformCaller(): void {
        $summary = category_edit_summary_end('SomeUser', 'CS1 errors: dates', false, false);
        $this->assertStringContainsString('| Suggested by SomeUser', $summary);
        $this->assertStringContainsString('[[Category:CS1 errors: dates]]', $summary);
        $this->assertStringContainsString('#UCB_Category', $summary);
        $this->assertStringNotContainsString('| #UCB_webform ', $summary);
        $this->assertSame('#UCB_Category', statistics_ucb_from_comment($summary));
    }

    public function testCategoryEditPriorityTemplateAndAutomatedTools(): void {
        $template = category_edit_summary_end('U', 'C', false, false, 'template');
        $this->assertStringContainsString('#UCB_template', $template);
        $this->assertStringNotContainsString('#UCB_Category', $template);
        $this->assertSame('#UCB_template', statistics_ucb_from_comment($template));

        $automated = category_edit_summary_end('U', 'C', false, false, 'automated_tools');
        $this->assertStringContainsString('#UCB_automated_tools', $automated);
        $this->assertStringNotContainsString('#UCB_Category', $automated);
        $this->assertSame('#UCB_automated_tools', statistics_ucb_from_comment($automated));
    }

    public function testCategoryEditFallsBackToCategoryTag(): void {
        foreach ([null, 'webform', 'toolbar', 'something-made-up'] as $edit) {
            $summary = category_edit_summary_end('U', 'C', false, false, $edit);
            $this->assertStringContainsString('#UCB_Category', $summary);
            $this->assertStringNotContainsString('#UCB_template', $summary);
            $this->assertStringNotContainsString('#UCB_automated_tools', $summary);
            $this->assertSame('#UCB_Category', statistics_ucb_from_comment($summary));
        }
    }

    public function testCategoryOverrideSuffixes(): void {
        $plain = category_edit_summary_end('U', 'C', false, false);
        $this->assertStringNotContainsString('Whitelisted', $plain);
        $this->assertStringNotContainsString('Developer', $plain);
        $dev_without_override = category_edit_summary_end('U', 'C', false, true);
        $this->assertStringNotContainsString('Whitelisted', $dev_without_override);
        $this->assertStringNotContainsString('Developer', $dev_without_override);

        $white = category_edit_summary_end('U', 'C', true, false);
        $this->assertStringContainsString('#UCB_Category', $white);
        $this->assertStringContainsString('Whitelisted category', $white);
        $this->assertSame('#UCB_Category', statistics_ucb_from_comment($white));

        $dev = category_edit_summary_end('U', 'C', true, true);
        $this->assertStringContainsString('Developer - max category limit override enabled', $dev);
        $this->assertSame('#UCB_Category', statistics_ucb_from_comment($dev));
    }

    public function testDeprecatedPersonalTagsFallThroughToOther(): void {
        foreach (['Headbomb', 'Smith609', 'arXiv'] as $edit) {
            $summary = process_page_edit_summary_end('SomeUser', true, $edit);
            $this->assertStringContainsString('#UCB_Other', $summary);
            $this->assertStringNotContainsString('#UCB_Headbomb', $summary);
            $this->assertStringNotContainsString('#UCB_Smith609', $summary);
            $this->assertStringNotContainsString('#UCB_arXiv', $summary);
            $this->assertSame('#UCB_Other', statistics_ucb_from_comment($summary));
        }
    }

    public function testProcessPageKnownCallersUnchanged(): void {
        $this->assertStringContainsString(
            '#UCB_toolbar',
            process_page_edit_summary_end('SomeUser', true, 'toolbar')
        );
        $this->assertStringContainsString(
            '#UCB_webform',
            process_page_edit_summary_end('SomeUser', true, 'webform')
        );
        $this->assertStringContainsString(
            '#UCB_automated_tools',
            process_page_edit_summary_end('SomeUser', true, 'automated_tools')
        );
        $this->assertStringContainsString(
            '#UCB_template',
            process_page_edit_summary_end('SomeUser', true, 'template')
        );
        $this->assertStringContainsString(
            '#UCB_Other',
            process_page_edit_summary_end('SomeUser', true, 'something-made-up')
        );
    }

    public function testProcessPageEmptyEditDefaults(): void {
        $this->assertStringContainsString(
            '#UCB_webform',
            process_page_edit_summary_end('SomeUser', true, null)
        );
        $this->assertStringContainsString(
            '#UCB_webform',
            process_page_edit_summary_end('SomeUser', true, '')
        );
        $this->assertStringContainsString(
            '#UCB_CommandLine',
            process_page_edit_summary_end('', false, null)
        );
    }

    public function testLinkedPagesDevOverrideLimitedToDevUsers(): void {
        $this->assertTrue(linked_pages_should_override_limit('AManWithNoPlan'));
        $this->assertTrue(linked_pages_should_override_limit('Redalert2fan'));
        $this->assertFalse(linked_pages_should_override_limit('Headbomb'));
        $this->assertFalse(linked_pages_should_override_limit('SomeUser'));
        $this->assertFalse(linked_pages_should_override_limit(''));
    }

    public function testProcessPageSuggestedByPrefixAndCliTagInteraction(): void {
        $html = process_page_edit_summary_end('SomeUser', true, 'toolbar');
        $this->assertStringContainsString('| Suggested by SomeUser', $html);
        $this->assertStringContainsString('#UCB_toolbar', $html);

        $cli = process_page_edit_summary_end('SomeUser', false, 'toolbar');
        $this->assertStringContainsString('#UCB_toolbar', $cli);
        $this->assertStringNotContainsString('Suggested by', $cli);
    }

    public function testBigRunTypeFromEditMatchesEditSummaryTags(): void {
        $this->assertSame('webform', big_run_type_from_edit(null));
        $this->assertSame('webform', big_run_type_from_edit(''));
        $this->assertSame('webform', big_run_type_from_edit('webform'));
        $this->assertSame('automated_tools', big_run_type_from_edit('automated_tools'));
        $this->assertSame('toolbar', big_run_type_from_edit('toolbar'));
        $this->assertSame('template', big_run_type_from_edit('template'));
        $this->assertSame('other', big_run_type_from_edit('testing')); // user-controlled, never exempt
        $this->assertSame('other', big_run_type_from_edit('something-made-up'));
    }

    public function testBigRunGateDecisionBypassesSinglesAndTestingButCountsDevConcurrency(): void {
        $this->assertFalse(big_run_gate_decision(4, 'category', 'SomeUser'));
        $this->assertTrue(big_run_gate_decision(5, 'category', 'SomeUser'));
        $this->assertTrue(big_run_gate_decision(5, 'webform', 'SomeUser'));
        $this->assertTrue(big_run_gate_decision(5, 'category', 'AManWithNoPlan'));
        $this->assertTrue(big_run_gate_decision(5, 'category', 'Redalert2fan'));
        $this->assertFalse(big_run_gate_decision(5, 'testing', 'SomeUser'));
    }

    public function testBigRunTrustedOperatorsAreTokenExemptButNotConcurrencyExempt(): void {
        $this->assertFalse(big_run_is_concurrency_exempt('category', 'AManWithNoPlan'));
        $this->assertTrue(big_run_is_token_exempt('category', 'AManWithNoPlan'));
        $this->assertTrue(big_run_is_concurrency_exempt('testing', 'SomeUser'));
        $this->assertTrue(big_run_is_token_exempt('testing', 'SomeUser'));
        $this->assertFalse(big_run_is_token_exempt('category', 'SomeUser'));
    }

    public function testBigRunHumanizeWaitUsesProvidedBackoff(): void {
        $this->assertSame('29 seconds', big_run_humanize_wait(29));
        $this->assertSame('59 seconds', big_run_humanize_wait(59));
        $this->assertSame('2 minutes', big_run_humanize_wait(100));
        $this->assertSame('1 second', big_run_humanize_wait(0));
    }

    public function testBigRunEffectiveRetryAfterIsConsistentForHeaderAndBody(): void {
        $this->assertSame(38, big_run_effective_retry_after('tokens', 29));
        $this->assertSame(30, big_run_effective_retry_after('total_full', null));
        $this->assertSame(30, big_run_effective_retry_after('large_full', 10));
        $this->assertSame(2, big_run_effective_retry_after('retry_later', 1));
    }

    public function testBigRunBusyHeadersMatchRenderedRetryPolicy(): void {
        $this->assertSame(
            ['status' => 503, 'retry_after' => '38', 'cache_control' => 'no-store'],
            big_run_busy_headers('tokens', 29)
        );
        $this->assertSame(
            ['status' => 503, 'retry_after' => '30', 'cache_control' => 'no-store'],
            big_run_busy_headers('total_full', null)
        );
    }

    public function testBigRunBusyPageMessagesDistinguishReasons(): void {
        $this->assertSame(
            'Citation Bot is currently at capacity with other bulk work (8 in progress). Please try again in about 30 seconds.',
            big_run_busy_page_message('total_full', 8, 30)
        );
        $this->assertSame(
            'Citation Bot\'s big-run quota is currently exhausted. Please try again in about 38 seconds.',
            big_run_busy_page_message('tokens', null, 38)
        );
        $this->assertSame(
            'Citation Bot could not check big-run availability right now. Please try again shortly.',
            big_run_busy_page_message('retry_later', null, 2)
        );
    }

    public function testExhaustedRetriesCountOncePerPageAndSuccessResets(): void {
        $failures = 0;
        $attempts = 0;
        $fail = static function () use (&$attempts): bool {
            ++$attempts;
            return false;
        };
        for ($page = 1; $page <= 5; ++$page) {
            $this->assertFalse(run_page_write($fail, $failures));
            $this->assertSame($page, $failures);
            $this->assertSame($page * (MAX_TRIES + 1), $attempts);
        }
        $attempts = 0;
        $this->assertTrue(run_page_write(static function () use (&$attempts): bool {
            return ++$attempts === 2;
        }, $failures));
        $this->assertSame(0, $failures);
    }

    public function testBatchStopsAfterFiveFailedPageWrites(): void {
        if (!function_exists('uopz_set_return')) {
            $this->markTestSkipped('Requires uopz');
        }
        $pages = [];
        $this->assertTrue(uopz_set_return(Page::class, 'get_text_from', static function (string $title) use (&$pages): bool {
            $pages[] = $title;
            return true;
        }, true));
        $this->assertTrue(uopz_set_return(Page::class, 'expand_text', true));
        $this->assertTrue(uopz_set_return(Page::class, 'write', false));
        $this->assertTrue(uopz_set_return('report_error', static function (string $message): never {
            throw new RuntimeException($message);
        }, true));
        ob_start();
        try {
            edit_a_list_of_pages(['One', 'Two', 'Three', 'Four', 'Five', 'Six'], new WikipediaBot(), 'Test');
            $this->fail('Expected the repeated write failure safeguard');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Stopping on page Five', $exception->getMessage());
        } finally {
            ob_end_clean();
            $this->assertTrue(uopz_unset_return('report_error'));
            $this->assertTrue(uopz_unset_return(Page::class, 'write'));
            $this->assertTrue(uopz_unset_return(Page::class, 'expand_text'));
            $this->assertTrue(uopz_unset_return(Page::class, 'get_text_from'));
        }
        $this->assertSame(['One', 'Two', 'Three', 'Four', 'Five'], $pages);
    }
}
