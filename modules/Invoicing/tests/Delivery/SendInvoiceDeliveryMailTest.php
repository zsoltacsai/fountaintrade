<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Delivery;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Mail\MailDeliveryStatus;
use FountainTrade\Core\Contracts\Mail\MailTracking;
use FountainTrade\Core\Contracts\Mail\TrackedMailReceipt;
use FountainTrade\Core\Events\MailDeliveryStatusChanged;
use FountainTrade\Invoicing\Delivery\DeliveryStatus;
use FountainTrade\Invoicing\Delivery\InvoiceDeliveryMail;
use FountainTrade\Invoicing\Jobs\SendInvoiceDeliveryMail;
use FountainTrade\Invoicing\Models\InvoiceDeliveryEvent;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithInvoiceTenants;
use FountainTrade\Invoicing\Tests\Concerns\PreparesInvoiceDeliveries;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

final class SendInvoiceDeliveryMailTest extends TestCase
{
    use InteractsWithInvoiceTenants;
    use PreparesInvoiceDeliveries;
    use RefreshDatabase;

    public function test_the_job_sends_the_mail_with_the_pdf_attached_and_records_the_receipt(): void
    {
        [$tenantId, , $invoice] = $this->deliveryTenant();
        $sender = $this->fakeSender();
        $delivery = $this->queuedDelivery($tenantId, $invoice, 'buyer@example.com');
        $delivery->forceFill(['message' => 'Köszönjük!', 'locale' => 'hu'])->save();

        $this->runJob($tenantId, $delivery->id);

        $this->assertCount(1, $sender->sent);
        [$mailable, $reference] = $sender->sent[0];
        $this->assertSame('invd-'.$delivery->id, $reference);
        $this->assertInstanceOf(InvoiceDeliveryMail::class, $mailable);
        $this->assertTrue($mailable->hasTo('buyer@example.com'));
        $this->assertTrue($mailable->hasFrom((string) config('mail.from.address'), 'Invoice Store'));
        $this->assertTrue($mailable->hasReplyTo('invoice@example.com'));
        $this->assertSame('Subject', $mailable->mailSubject);
        $this->assertCount(1, $mailable->attachments());
        $this->assertStringContainsString('Köszönjük!', $mailable->render());
        $this->assertStringContainsString('invd-'.$delivery->id.'.'.$tenantId.'@', $mailable->messageId);

        $fresh = $delivery->fresh();
        $this->assertSame(DeliveryStatus::Sent, $fresh?->status);
        $this->assertSame('tracked', $fresh->tracking);
        $this->assertSame('msg_1', $fresh->provider_message_id);
        $this->assertNotNull($fresh->sent_at);
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'invoicing.invoice.sent')->count());
        $this->assertStringNotContainsString('buyer@example.com', (string) json_encode(DB::table('core_audit_logs')->where('action', 'invoicing.invoice.sent')->get()));
    }

    public function test_the_attachment_is_byte_identical_to_the_stored_pdf_for_own_and_provider_invoices(): void
    {
        [$tenantId, $manager, $own] = $this->deliveryTenant();
        $provider = $this->storedInvoice($tenantId, $manager, 'provider');
        DB::table('invoicing_invoices')->where('id', $provider->id)->update(['provider_code' => 'billingo', 'provider_invoice_id' => 'bil-1']);
        $sender = $this->fakeSender();
        $first = $this->queuedDelivery($tenantId, $own);
        $second = $this->queuedDelivery($tenantId, $provider);

        $this->runJob($tenantId, $first->id);
        $this->runJob($tenantId, $second->id);

        foreach ([[$own, 0], [$provider, 1]] as [$invoice, $index]) {
            $mailer = Mail::mailer('array');
            $mailer->send($sender->sent[$index][0]);
            $transport = $mailer->getSymfonyTransport();
            $this->assertInstanceOf(ArrayTransport::class, $transport);
            $email = $transport->messages()->last()?->getOriginalMessage();

            $this->assertInstanceOf(Email::class, $email);
            $this->assertCount(1, $email->getAttachments());
            $this->assertSame((string) Storage::disk('s3')->get((string) $invoice->pdf_path), $email->getAttachments()[0]->getBody());
            $this->assertSame('application/pdf', $email->getAttachments()[0]->getMediaType().'/'.$email->getAttachments()[0]->getMediaSubtype());
        }

        $this->assertSame(DeliveryStatus::Sent, $second->fresh()?->status);
    }

    public function test_the_reply_to_and_the_from_name_follow_the_tenant(): void
    {
        [$tenantId, , $invoice] = $this->deliveryTenant();
        $sender = $this->fakeSender();
        DB::table('core_tenant_profiles')->where('tenant_id', $tenantId)->update(['contact_email' => 'billing@store.example']);
        DB::table('tenants')->where('id', $tenantId)->update(['name' => "Store\r\nBcc: x@example.com"]);
        $delivery = $this->queuedDelivery($tenantId, $invoice);

        $this->runJob($tenantId, $delivery->id);

        $mailable = $sender->sent[0][0];
        $this->assertTrue($mailable->hasReplyTo('billing@store.example'));
        $this->assertTrue($mailable->hasFrom((string) config('mail.from.address'), 'Store Bcc: x@example.com'));
    }

    public function test_a_second_run_of_the_same_delivery_does_not_send_again(): void
    {
        [$tenantId, , $invoice] = $this->deliveryTenant();
        $sender = $this->fakeSender();
        $delivery = $this->queuedDelivery($tenantId, $invoice);

        $this->runJob($tenantId, $delivery->id);
        $this->runJob($tenantId, $delivery->id);

        $this->assertCount(1, $sender->sent);
    }

    public function test_an_untracked_mailer_leaves_the_delivery_as_sent_without_a_provider_id(): void
    {
        [$tenantId, , $invoice] = $this->deliveryTenant();
        $this->fakeSender(new TrackedMailReceipt(MailTracking::Untracked, null));
        $delivery = $this->queuedDelivery($tenantId, $invoice);

        $this->runJob($tenantId, $delivery->id);

        $fresh = $delivery->fresh();
        $this->assertSame(DeliveryStatus::Sent, $fresh?->status);
        $this->assertSame('untracked', $fresh->tracking);
        $this->assertNull($fresh->provider_message_id);
    }

    public function test_the_delivery_is_claimed_before_the_mail_leaves(): void
    {
        [$tenantId, , $invoice] = $this->deliveryTenant();
        $sender = $this->fakeSender();
        $delivery = $this->queuedDelivery($tenantId, $invoice);
        $seen = [];
        $sender->beforeSending = function () use ($delivery, &$seen): void {
            $row = DB::table('invoicingmail_deliveries')->where('id', $delivery->id)->first();
            $seen = [$row?->status, $row?->attempt_token !== null, $row?->claimed_at !== null];
        };

        $this->runJob($tenantId, $delivery->id);

        $this->assertSame(['sending', true, true], $seen);
        $this->assertSame(DeliveryStatus::Sent, $delivery->fresh()?->status);
    }

    public function test_a_retry_after_a_crash_following_the_send_does_not_send_again(): void
    {
        [$tenantId, , $invoice] = $this->deliveryTenant();
        $sender = $this->fakeSender();
        $delivery = $this->queuedDelivery($tenantId, $invoice);
        $delivery->forceFill(['status' => DeliveryStatus::Sending, 'attempt_token' => 'crashed', 'claimed_at' => now()])->save();

        $this->runJob($tenantId, $delivery->id);
        $this->runJob($tenantId, $delivery->id);

        $this->assertSame([], $sender->sent);
        $this->assertSame(DeliveryStatus::Sending, $delivery->fresh()?->status);
    }

    public function test_an_unconfirmed_send_is_never_retried_automatically_and_a_provider_event_reconciles_it(): void
    {
        [$tenantId, , $invoice] = $this->deliveryTenant();
        $sender = $this->fakeSender();
        $sender->failureAfterSending = new RuntimeException('connection lost after the provider accepted the mail');
        $delivery = $this->queuedDelivery($tenantId, $invoice);

        $this->runJob($tenantId, $delivery->id);
        $this->runJob($tenantId, $delivery->id);

        $this->assertCount(1, $sender->sent);
        $fresh = $delivery->fresh();
        $this->assertSame(DeliveryStatus::Failed, $fresh?->status);
        $this->assertSame('send_unconfirmed', $fresh->failure_code);
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'invoicing.invoice.delivery_failed')->count());

        event(new MailDeliveryStatusChanged('evt-late', 'msg_late', 'invd-'.$delivery->id, MailDeliveryStatus::Delivered, [], false, null, CarbonImmutable::now()));

        $reconciled = $delivery->fresh();
        $this->assertSame(DeliveryStatus::Delivered, $reconciled?->status);
        $this->assertNull($reconciled->failure_code);
        $this->assertNull($reconciled->failed_at);
        $this->assertSame('msg_late', $reconciled->provider_message_id);
        $this->assertNotNull($reconciled->delivered_at);
    }

    public function test_a_failure_before_the_claim_is_retried_and_failed_marks_it(): void
    {
        [$tenantId, , $invoice] = $this->deliveryTenant();
        $this->fakeSender();
        $delivery = $this->queuedDelivery($tenantId, $invoice);

        (new SendInvoiceDeliveryMail($tenantId, $delivery->id))->failed(new RuntimeException('storage down'));

        $fresh = $delivery->fresh();
        $this->assertSame(DeliveryStatus::Failed, $fresh?->status);
        $this->assertSame('send_failed', $fresh->failure_code);
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'invoicing.invoice.delivery_failed')->count());
        $this->assertSame(1, InvoiceDeliveryEvent::query()->where('delivery_id', $delivery->id)->where('type', 'failed')->count());
    }

    public function test_a_job_killed_while_sending_leaves_the_delivery_unconfirmed(): void
    {
        [$tenantId, , $invoice] = $this->deliveryTenant();
        $delivery = $this->queuedDelivery($tenantId, $invoice, status: DeliveryStatus::Sending);

        (new SendInvoiceDeliveryMail($tenantId, $delivery->id))->failed(new RuntimeException('timeout'));

        $this->assertSame('send_unconfirmed', $delivery->fresh()?->failure_code);
    }

    public function test_a_missing_pdf_fails_the_delivery_without_sending(): void
    {
        [$tenantId, , $invoice] = $this->deliveryTenant();
        $sender = $this->fakeSender();
        $delivery = $this->queuedDelivery($tenantId, $invoice);
        DB::table('invoicing_invoices')->where('id', $invoice->id)->update(['pdf_deleted_at' => now()]);

        $this->runJob($tenantId, $delivery->id);

        $this->assertSame([], $sender->sent);
        $this->assertSame('pdf_missing', $delivery->fresh()?->failure_code);
        $this->assertSame(DeliveryStatus::Failed, $delivery->fresh()->status);
    }

    public function test_a_cleared_recipient_fails_the_delivery_without_sending(): void
    {
        [$tenantId, , $invoice] = $this->deliveryTenant();
        $sender = $this->fakeSender();
        $delivery = $this->queuedDelivery($tenantId, $invoice);
        $delivery->forceFill(['recipient' => null])->save();

        $this->runJob($tenantId, $delivery->id);

        $this->assertSame([], $sender->sent);
        $this->assertSame('recipient_unavailable', $delivery->fresh()?->failure_code);
    }

    public function test_a_job_of_another_tenant_does_not_touch_the_delivery(): void
    {
        [$tenantId, , $invoice] = $this->deliveryTenant();
        $sender = $this->fakeSender();
        $delivery = $this->queuedDelivery($tenantId, $invoice);
        [$otherTenantId] = $this->tenantWithMember();
        $this->actAsTenant($otherTenantId);

        $this->runJob($otherTenantId, $delivery->id);

        $this->assertSame([], $sender->sent);
        $this->actAsTenant($tenantId);
        $this->assertSame(DeliveryStatus::Queued, $delivery->fresh()?->status);
    }

    private function runJob(int $tenantId, int $deliveryId): void
    {
        $this->actAsTenant($tenantId);
        $this->app->call([new SendInvoiceDeliveryMail($tenantId, $deliveryId), 'handle']);
    }
}
