<?php

declare(strict_types=1);

namespace App\Modules\Setup\Reach;

use App\Core\Data\TestOutcome;
use App\Core\Http\BoundedSink;
use App\Core\Http\SafeAddress;
use Illuminate\Http\Client\ConnectionException;
use InvalidArgumentException;

/** Tries the address of this server before it is saved and before links in mails begin with it. */
final readonly class AddressTest
{
    private const int TIMEOUT_SECONDS = 5;

    private const int CONNECT_SECONDS = 3;

    private const int LARGEST_ANSWER_BYTES = 10_000;

    public function __construct(private SafeAddress $addresses) {}

    /**
     * @param  string|null  $openAddress  The address in the browser of the person who asks. It works, as the page shows.
     */
    public function run(string $address, ?string $openAddress): TestOutcome
    {
        $address = rtrim($address, '/');

        if ($openAddress !== null && strcasecmp(rtrim($openAddress, '/'), $address) === 0) {
            return TestOutcome::passed(__('You have this address open right now, so it works.'));
        }

        $nonce = AddressProof::nonce();
        $target = "{$address}/api/v1/address-proof/{$nonce}";

        try {
            $proof = $this->addresses->client($target)
                ->timeout(self::TIMEOUT_SECONDS)
                ->connectTimeout(self::CONNECT_SECONDS)
                ->acceptJson()
                ->sink(BoundedSink::open(self::LARGEST_ANSWER_BYTES))
                ->get($target)
                ->json('proof');
        } catch (InvalidArgumentException $exception) {
            return TestOutcome::failed($exception->getMessage());
        } catch (ConnectionException) {
            return TestOutcome::failed(__('Nothing answers at this address when the server tries it. Check the name, the port and the certificate.'));
        }

        return is_string($proof) && hash_equals(AddressProof::of($nonce), $proof)
            ? TestOutcome::passed(__('The address leads to this server.'))
            : TestOutcome::failed(__('Something answers at this address, but it is not this server.'));
    }
}
