<?php

namespace Kirki\Ecommerce\Tests\Integration;

use Kirki\Ecommerce\App\Actions\Review\CreateReviewsAction;
use Kirki\Ecommerce\App\Actions\Review\DeleteReviewAction;
use Kirki\Ecommerce\App\Actions\Review\UpdateReviewAction;
use Kirki\Ecommerce\App\Constants\Hooks\DevHookNames;
use Kirki\Ecommerce\App\Constants\Product\ProductStatus;
use Kirki\Ecommerce\App\Constants\Review\ReviewStatus;
use Kirki\Ecommerce\App\DTO\Review\CreateReviewDTO;
use Kirki\Ecommerce\App\DTO\Review\UpdateReviewDTO;
use Kirki\Ecommerce\App\Models\Review;
use Kirki\Ecommerce\App\Models\ReviewReply;
use Kirki\Ecommerce\App\Services\ReviewService;
use Kirki\Ecommerce\Framework\Exceptions\HttpException;
use Kirki\Ecommerce\Framework\Exceptions\NotFoundException;
use Kirki\Ecommerce\Tests\Support\CreatesReviewFixtures;
use Kirki\Ecommerce\Tests\Support\CreatesTestProducts;
use Kirki\Ecommerce\Tests\Support\RestTestCase;

use function Kirki\Ecommerce\Framework\app;

class ReviewWriteTest extends RestTestCase
{
    use CreatesReviewFixtures;
    use CreatesTestProducts;

    /**
     * Calls recorded by the hook listener, keyed by hook name.
     *
     * @var array<string, array<int, array>>
     * @since 1.1.0
     */
    protected $hook_calls = [];

    /**
     * Listen to the review hooks.
     *
     * @return void
     * @since 1.1.0
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->hook_calls = [];
        foreach ([
            DevHookNames::REVIEW_CREATED,
            DevHookNames::REVIEW_STATUS_CHANGED,
            DevHookNames::REVIEW_DELETED,
        ] as $hook) {
            add_action($hook, function (...$args) use ($hook) {
                $this->hook_calls[$hook][] = $args;
            }, 10, 3);
        }

        $this->configure_reviews();
    }

    /**
     * Create a published product and return its ID.
     *
     * @return int
     * @since 1.1.0
     */
    protected function published_product(): int
    {
        return (int) $this->create_product(['status' => ProductStatus::PUBLISHED])['id'];
    }

    /**
     * Build review data.
     *
     * @param int                  $product_id Product ID.
     * @param int                  $user_id    User ID of the author.
     * @param array<string, mixed> $overrides  Values to change.
     * @return CreateReviewDTO
     * @since 1.1.0
     */
    protected function review_data(int $product_id, int $user_id, array $overrides = []): CreateReviewDTO
    {
        return new CreateReviewDTO(array_merge([
            'product_id' => $product_id,
            'user_id' => $user_id,
            'rating' => 4,
            'title' => 'Softest sweatshirt',
            'content' => 'The fabric is thick without being heavy and the colour is lovely.',
        ], $overrides));
    }

    /**
     * Run the create action with one entry.
     *
     * @param CreateReviewDTO $dto Review data; its `user_id` is the author.
     * @return Review
     * @since 1.1.0
     */
    protected function create_review(CreateReviewDTO $dto): Review
    {
        return app(CreateReviewsAction::class)->execute((int) $dto->user_id, [$dto])[0];
    }

    /**
     * Run a callable and return the status of the HTTP exception it throws.
     *
     * @param callable $callback Code that must be refused.
     * @return int
     * @since 1.1.0
     */
    protected function status_of_refusal(callable $callback): int
    {
        try {
            $callback();
        } catch (HttpException | NotFoundException $exception) {
            return (int) $exception->getCode();
        }

        $this->fail('The call was not refused.');
    }

    /**
     * Automatic moderation approves a new review and manual moderation holds it.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_moderation_setting_decides_the_first_status(): void
    {
        $product_id = $this->published_product();

        $this->configure_reviews(['review_moderation' => 'auto']);
        $this->assertSame(ReviewStatus::APPROVED, $this->create_review($this->review_data($product_id, $this->create_shopper()))->status);

        $this->configure_reviews(['review_moderation' => 'manual']);
        $this->assertSame(ReviewStatus::PENDING, $this->create_review($this->review_data($product_id, $this->create_shopper()))->status);
        $this->assertSame(ReviewStatus::PENDING, $this->create_review($this->review_data($product_id, $this->create_shopper(), ['content' => null]))->status);
    }

    /**
     * A rating with no title and no text has nothing to check, so manual moderation publishes it at once.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_rating_only_review_is_published_under_manual_moderation(): void
    {
        $this->configure_reviews(['review_moderation' => 'manual']);

        $review = $this->create_review($this->review_data($this->published_product(), $this->create_shopper(), ['title' => ' ', 'content' => '']));

        $this->assertSame(ReviewStatus::APPROVED, $review->status);
    }

    /**
     * A rating with no text is accepted and an empty title is stored as null.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_rating_without_text_is_accepted(): void
    {
        $review = $this->create_review($this->review_data($this->published_product(), $this->create_shopper(), ['title' => '  ', 'content' => '']));

        $this->assertNull($review->title);
        $this->assertNull($review->content);
    }

    /**
     * A logged-in review takes its name and email from the account and is verified by a delivered order.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_logged_in_review_uses_the_account_and_is_verified(): void
    {
        $this->configure_reviews(['review_permission' => 'verified_buyers']);
        $product_id = $this->published_product();
        $user_id = $this->create_shopper(['display_name' => 'Daniel Brooks', 'user_email' => 'Daniel@Example.com']);
        $order = $this->create_order_for_user($user_id, [$product_id]);

        $review = $this->create_review($this->review_data($product_id, $user_id, [
            'author_name' => 'Someone Else',
            'author_email' => 'other@example.com',
        ]));

        $this->assertSame('Daniel Brooks', $review->author_name);
        $this->assertSame('daniel@example.com', $review->author_email);
        $this->assertSame($user_id, $review->user_id);
        $this->assertTrue($review->is_verified);
        $this->assertSame((int) $this->order_item_of($order, $product_id)->id, $review->order_item_id);
    }

    /**
     * A logged-in user without a purchase can review under a looser permission and is not verified.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_logged_in_review_without_a_purchase_is_unverified(): void
    {
        $this->configure_reviews(['review_permission' => 'logged_in']);

        $review = $this->create_review($this->review_data($this->published_product(), $this->create_shopper()));

        $this->assertFalse($review->is_verified);
    }

    /**
     * Refused submits answer 403 and 404.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_refused_submits_answer_the_status_of_the_reason(): void
    {
        $product_id = $this->published_product();
        $user_id = $this->create_shopper();

        $this->configure_reviews(['review_permission' => 'verified_buyers']);
        $this->assertSame(403, $this->status_of_refusal(function () use ($product_id, $user_id) {
            $this->create_review($this->review_data($product_id, $user_id));
        }));

        $this->configure_reviews(['review_permission' => 'logged_in']);
        $draft = (int) $this->create_product(['status' => ProductStatus::DRAFT])['id'];
        $this->assertSame(404, $this->status_of_refusal(function () use ($draft, $user_id) {
            $this->create_review($this->review_data($draft, $user_id));
        }));

        $this->configure_reviews(['is_enabled_reviews' => false]);
        $this->assertSame(403, $this->status_of_refusal(function () use ($product_id, $user_id) {
            $this->create_review($this->review_data($product_id, $user_id));
        }));
        $this->assertSame(0, Review::where('product_id', $product_id)->count());
    }

    /**
     * A user who already reviewed cannot review again.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_second_review_by_a_user_answers_409(): void
    {
        $this->configure_reviews(['review_permission' => 'logged_in']);
        $product_id = $this->published_product();
        $user_id = $this->create_shopper();
        $first = $this->create_review($this->review_data($product_id, $user_id));

        $status = $this->status_of_refusal(function () use ($product_id, $user_id) {
            $this->create_review($this->review_data($product_id, $user_id, ['rating' => 1]));
        });

        $this->assertSame(409, $status);
        $this->assertSame(1, Review::where('product_id', $product_id)->count());
        $this->assertSame(4, Review::find($first->id)->rating);
    }

    /**
     * Two submissions that pass the pre-check at once still give one review and a 409.
     *
     * The service is called twice without the pre-check, which is what a lost race looks like.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_database_duplicate_is_mapped_to_409(): void
    {
        $this->markTestSkipped(
            'Blocked by a framework bug: Connection::is_unique_constraint_error() looks for "Integrity constraint violation: 1062", '
            . 'but wpdb reports "Duplicate entry ...", so a duplicate key surfaces as QueryException and never as UniqueConstraintViolationException. '
            . 'Remove this skip once the framework recognises the wpdb message.'
        );

        $product_id = $this->published_product();
        $user_id = $this->create_shopper();
        $service = app(ReviewService::class);
        $dto = $this->review_data($product_id, $user_id, ['author_name' => 'A', 'author_email' => 'racer@example.com']);
        $service->create($dto);

        $status = $this->status_of_refusal(function () use ($service, $dto) {
            $service->create($dto);
        });

        $this->assertSame(409, $status);
        $this->assertSame(1, Review::where('product_id', $product_id)->count());
    }

    /**
     * The created hook fires once with the review.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_created_hook_fires_once_with_the_review(): void
    {
        $review = $this->create_review($this->review_data($this->published_product(), $this->create_shopper()));

        $calls = $this->hook_calls[DevHookNames::REVIEW_CREATED] ?? [];
        $this->assertCount(1, $calls);
        $this->assertSame((int) $review->id, (int) $calls[0][0]->id);
    }

    /**
     * An edit under automatic moderation keeps the status and the verified flag.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_edit_under_auto_moderation_keeps_the_status(): void
    {
        $this->configure_reviews(['review_permission' => 'verified_buyers', 'review_moderation' => 'auto']);
        $product_id = $this->published_product();
        $user_id = $this->create_shopper();
        $this->create_order_for_user($user_id, [$product_id]);
        $review = $this->create_review($this->review_data($product_id, $user_id));

        $updated = app(UpdateReviewAction::class)->execute($review->id, $user_id, new UpdateReviewDTO([
            'rating' => 2,
            'title' => 'Changed my mind',
            'content' => 'The sleeves turned out to be a bit too long for me.',
        ]));

        $this->assertSame(ReviewStatus::APPROVED, $updated->status);
        $this->assertSame(2, $updated->rating);
        $this->assertSame('Changed my mind', $updated->title);
        $this->assertTrue($updated->is_verified);
        $this->assertArrayNotHasKey(DevHookNames::REVIEW_STATUS_CHANGED, $this->hook_calls);
    }

    /**
     * An edit under manual moderation sends the review back to pending and fires the status hook.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_edit_under_manual_moderation_returns_to_pending(): void
    {
        $this->configure_reviews(['review_permission' => 'logged_in', 'review_moderation' => 'auto']);
        $product_id = $this->published_product();
        $user_id = $this->create_shopper();
        $review = $this->create_review($this->review_data($product_id, $user_id));
        $this->configure_reviews(['review_moderation' => 'manual']);

        $updated = app(UpdateReviewAction::class)->execute($review->id, $user_id, new UpdateReviewDTO(['rating' => 3, 'content' => 'It shrank a little after the first wash.']));

        $this->assertSame(ReviewStatus::PENDING, $updated->status);
        $calls = $this->hook_calls[DevHookNames::REVIEW_STATUS_CHANGED] ?? [];
        $this->assertCount(1, $calls);
        $this->assertSame(ReviewStatus::APPROVED, $calls[0][1]);

        $updated = app(UpdateReviewAction::class)->execute($review->id, $user_id, new UpdateReviewDTO(['rating' => 3]));
        $this->assertSame(ReviewStatus::APPROVED, $updated->status, 'Removing all text leaves a rating with nothing to check.');
    }

    /**
     * Under manual moderation a new rating with the same text stays published, and only a real change by the author sets the edit date.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_rating_only_edit_needs_no_new_approval(): void
    {
        $this->configure_reviews(['review_permission' => 'logged_in', 'review_moderation' => 'manual']);
        $user_id = $this->create_shopper();
        $text = ['title' => 'Nice shirt', 'content' => 'The fabric is soft and it fits well.'];
        $written_at = gmdate('Y-m-d H:i:s', time() - DAY_IN_SECONDS);
        $review = $this->make_review($this->published_product(), $text + ['user_id' => $user_id, 'rating' => 5, 'created_at' => $written_at, 'status' => ReviewStatus::PENDING]);
        app(ReviewService::class)->set_status($review->id, ReviewStatus::APPROVED);
        $edit = fn($values) => app(UpdateReviewAction::class)->execute($review->id, $user_id, new UpdateReviewDTO($values));

        $edit($text + ['rating' => 5]);
        $saved = Review::find($review->id);
        $this->assertSame(ReviewStatus::APPROVED, $saved->status);
        $this->assertSame($written_at, (string) $saved->updated_at);

        $edit($text + ['rating' => 2]);
        $saved = Review::find($review->id);
        $this->assertSame(ReviewStatus::APPROVED, $saved->status);
        $this->assertSame(2, $saved->rating);
        $this->assertEqualsWithDelta(time(), strtotime($saved->updated_at . ' UTC'), 60);

        $edit(['title' => 'Too small', 'rating' => 2] + $text);
        $this->assertSame(ReviewStatus::PENDING, Review::find($review->id)->status);
    }

    /**
     * An edit of a spam review leaves it as spam.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_edit_keeps_a_spam_review_as_spam(): void
    {
        $this->configure_reviews(['review_permission' => 'logged_in', 'review_moderation' => 'manual']);
        $product_id = $this->published_product();
        $user_id = $this->create_shopper();
        $review = $this->make_review($product_id, ['user_id' => $user_id, 'status' => ReviewStatus::SPAM]);

        $updated = app(UpdateReviewAction::class)->execute($review->id, $user_id, new UpdateReviewDTO(['rating' => 3]));

        $this->assertSame(ReviewStatus::SPAM, $updated->status);
    }

    /**
     * Editing or deleting another user's review answers 404 and changes nothing.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_other_users_review_cannot_be_edited_or_deleted(): void
    {
        $product_id = $this->published_product();
        $owner = $this->create_shopper();
        $stranger = $this->create_shopper();
        $review = $this->make_review($product_id, ['user_id' => $owner]);

        $this->assertSame(404, $this->status_of_refusal(function () use ($review, $stranger) {
            app(UpdateReviewAction::class)->execute($review->id, $stranger, new UpdateReviewDTO(['rating' => 1]));
        }));
        $this->assertSame(404, $this->status_of_refusal(function () use ($review, $stranger) {
            app(DeleteReviewAction::class)->execute($review->id, $stranger);
        }));
        $this->assertSame(5, Review::find($review->id)->rating);
    }

    /**
     * The author cannot delete a hidden or spam review, because a new one would get past the merchant.
     *
     * @dataProvider rejected_statuses
     *
     * @param string $status The status the merchant set.
     * @return void
     * @since 1.1.0
     */
    public function test_rejected_review_cannot_be_deleted_by_its_author(string $status): void
    {
        $user_id = $this->create_shopper();
        $review = $this->make_review($this->published_product(), ['user_id' => $user_id, 'status' => $status]);

        $this->assertSame(403, $this->status_of_refusal(function () use ($review, $user_id) {
            app(DeleteReviewAction::class)->execute($review->id, $user_id);
        }));
        $this->assertNotNull(Review::find($review->id));
    }

    /**
     * List the statuses of a rejected review.
     *
     * @return array<int, string[]>
     * @since 1.1.0
     */
    public function rejected_statuses(): array
    {
        return [[ReviewStatus::HIDDEN], [ReviewStatus::SPAM]];
    }

    /**
     * Deleting a review removes its replies, fires the hook and frees the slot for a new review.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_delete_then_review_again(): void
    {
        $this->configure_reviews(['review_permission' => 'logged_in']);
        $product_id = $this->published_product();
        $user_id = $this->create_shopper();
        $review = $this->create_review($this->review_data($product_id, $user_id));
        ReviewReply::create(['review_id' => $review->id, 'content' => 'Thanks!']);

        app(DeleteReviewAction::class)->execute($review->id, $user_id);

        $this->assertNull(Review::find($review->id));
        $this->assertSame(0, ReviewReply::where('review_id', $review->id)->count());
        $this->assertCount(1, $this->hook_calls[DevHookNames::REVIEW_DELETED] ?? []);

        $again = $this->create_review($this->review_data($product_id, $user_id));
        $this->assertNotSame((int) $review->id, (int) $again->id);
    }
}
