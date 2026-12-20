<?php

declare(strict_types=1);

namespace Tests\FakeServices\OnlyFans;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class FakeUpstreamController
{
    public function __construct(private ScriptStore $scriptStore)
    {
    }

    public function __invoke(Request $request, string $username): Response
    {
        $client = (string) $request->header('x-bc');
        $step = $this->scriptStore->next($client);

        if ($step === null) {
            return response()->json(['error' => ['code' => 404, 'message' => 'No fake script for this client']], 404);
        }

        usleep($step->getDelayMs() * 1000);
        $this->scriptStore->record($client, $step->getStatus().':'.($step->getFixture() ?? 'empty'));

        if ($step->getFixture() === null) {
            return response('', $step->getStatus());
        }

        $body = json_decode(file_get_contents(base_path("tests/Fixtures/upstream/{$step->getFixture()}.json")), true);

        if (array_key_exists('revision', $body)) {
            $body['revision'] = $step->getRevision() ?? $this->scriptStore->nextRevision($username, $body['revision']);
        }

        return response()->json($body, $step->getStatus());
    }
}
