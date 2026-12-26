<?php
// Installed Pro dependencies; fake HTTP, logging, and clocks. No database writes.
require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(function (Throwable $e) { fwrite(STDERR, (string) $e); exit(1); });
require __DIR__.'/../ManagesInstagramResources.php';
use Illuminate\Support\Facades\{Http, Log};
use Inovector\Mixpost\Support\SocialProviderResponse;
use Inovector\Mixpost\Enums\SocialProviderResponseStatus as Status;
Log::swap(new Psr\Log\NullLogger);
Http::preventStrayRequests();
class InstagramFixture {
    use Inovector\Mixpost\SocialProviders\Meta\Concerns\ManagesInstagramResources;
    public array $values = ['provider_id'=>'fixture-account'];
    public array $states = [];
    public int $checks=0;
    public function response($status, array $context, int $retryAfter = 0): SocialProviderResponse
    {
        return new SocialProviderResponse($status, $context, retryAfter: $retryAfter);
    }
    public function getContainer($id): SocialProviderResponse {
        $this->checks++;
        $state=count($this->states)>1 ? array_shift($this->states) : $this->states[0];
        return $this->response(Status::OK,$state);
    }
    public function resumeCarouselChild(string $id): SocialProviderResponse {
        return $this->settlePendingCarouselItem(['pending_container_id' => $id], 1);
    }
    protected function resolveApiDomain(): string { return 'https://graph.test'; }
    protected function getAccessToken(): array { return ['access_token'=>'fixture-token']; }
    protected function http(): string { return Http::class; }
    protected function buildResponse($r): SocialProviderResponse { return $this->response($r->successful()?Status::OK:Status::ERROR,$r->json()); }
}
function checkInstagram(bool $ok,string $message): void { if(!$ok) throw new RuntimeException($message); }
foreach(['ERROR','EXPIRED','PUBLISHED','UNKNOWN',null] as $state) {
    Http::swap(new Illuminate\Http\Client\Factory);
    Http::fake();
    $p=new InstagramFixture;
    $p->states=[['status_code'=>$state,'status'=>'Error: Media upload has failed with error code 2207082']];
    $r=$p->publishContainer('container-fixture');
    checkInstagram($r->hasError(), 'Non-ready state must fail safely');
    checkInstagram(count(Http::recorded())===0, 'Non-ready state must never call media_publish');
    if($state==='ERROR') checkInstagram($r->context()['phase']==='instagram_container_processing' && $r->context()['container_id']==='container-fixture','Terminal failure must retain provenance');
}
Http::swap(new Illuminate\Http\Client\Factory);
Http::fake(['graph.test/*'=>Http::response(['id'=>'published-fixture'])]);
$p=new InstagramFixture;
$p->states=[['status_code'=>'IN_PROGRESS'],['status_code'=>'FINISHED']];
$r=$p->publishContainer('container-ready');
checkInstagram($r->isPending() && $p->checks === 1 && count(Http::recorded()) === 0,
    'An in-progress container releases the worker after one check');
$checkpoint = $r->context()['resume']['state'];
checkInstagram($checkpoint['container_id'] === 'container-ready' && $r->retryAfter() > 0,
    'Pending work persists the same container and a bounded delay');
$r=$p->publishContainer($checkpoint['container_id'], 1);
checkInstagram($r->id()==='published-fixture' && count(Http::recorded())===1,'Ready container publishes once');
checkInstagram(Http::recorded()[0][0]['creation_id']==='container-ready','Publish uses checked container');
Http::swap(new Illuminate\Http\Client\Factory);
Http::fake(['graph.test/*'=>Http::response(['error'=>['message'=>'2207082']],400)]);
$p=new InstagramFixture;$p->states=[['status_code'=>'FINISHED']];
$r=$p->publishContainer('container-ready');
checkInstagram($r->hasError() && !isset($r->context()['phase']),'Publish endpoint errors must never be marked retryable upload failures');
echo "PASS: terminal provenance; expired/published/unknown guards; nonblocking checkpoint resume; single publication; no publish-error retry marker\n";

foreach ([[null, 'ERROR'], ['Media failed with 2207003', 'Media failed with 2207003']] as [$detail, $key]) {
    $p = new InstagramFixture;
    $p->states = [['status_code' => 'ERROR', 'status' => $detail]];
    foreach ([$p->publishContainer('failed-container'), $p->resumeCarouselChild('failed-container')] as $response) {
        checkInstagram($response->context()['errors'] === [$key], 'Terminal and resumed failures preserve a provider translation key');
        checkInstagram($response->context()['container_id'] === 'failed-container', 'Terminal and resumed failures retain the checked container');
    }
}
app()->setLocale('en-GB');
checkInstagram(str_contains(Inovector\Mixpost\SocialProviders\Meta\InstagramProvider::mapErrorMessage('ERROR'), 'could not process'), 'Bare error receives the upstream explanation');
checkInstagram(str_contains(Inovector\Mixpost\SocialProviders\Meta\InstagramProvider::mapErrorMessage('Media failed with 2207003'), 'too long to download'), 'Provider subcode receives the upstream explanation');
echo "PASS: upstream explanations for normal and resumed Instagram failures preserve container identity\n";

// Preserve the live media-download retry safeguard found during source reconciliation.
class InstagramDownloadFixture extends InstagramFixture {
    public array $downloadWaits = [];
    public function create(): SocialProviderResponse { return $this->createInstagramMediaContainer(['image_url'=>'https://media.test/fixture.jpg'],30); }
    protected function waitForInstagramMediaDownloadRetry(int $attempt): void { $this->downloadWaits[] = $attempt; }
}
$downloadFailure = ['error'=>['code'=>-2, 'error_subcode'=>2207003, 'message'=>'Rejected before container creation']];
Http::swap(new Illuminate\Http\Client\Factory);
Http::fakeSequence()->push($downloadFailure,400)->push(['id'=>'accepted-container'],200);
$p = new InstagramDownloadFixture; $r = $p->create();
checkInstagram($r->isOk() && $r->id()==='accepted-container' && count(Http::recorded())===2 && $p->downloadWaits===[1], 'Definite pre-container rejection can retry once and recover');
Http::swap(new Illuminate\Http\Client\Factory);
Http::fake(['graph.test/*'=>Http::response($downloadFailure,400)]);
$p = new InstagramDownloadFixture; $r = $p->create();
checkInstagram($r->hasError() && count(Http::recorded())===3 && $p->downloadWaits===[1,2], 'Download rejection retries are capped at three requests');
foreach ([['error'=>['code'=>-1,'error_subcode'=>2207003]], ['error'=>['code'=>-2,'error_subcode'=>2207004]], ['id'=>'accepted-container']+$downloadFailure] as $unsafe) {
    Http::swap(new Illuminate\Http\Client\Factory);
    Http::fake(['graph.test/*'=>Http::response($unsafe,400)]);
    $p = new InstagramDownloadFixture; $p->create();
    checkInstagram(count(Http::recorded())===1 && $p->downloadWaits===[], 'Other failures or an accepted container must not replay creation');
}
Http::swap(new Illuminate\Http\Client\Factory);
$calls = 0;
Http::fake(function () use (&$calls) { $calls++; throw new Illuminate\Http\Client\ConnectionException('Injected lost response'); });
$p = new InstagramDownloadFixture; $failed = false;
try { $p->create(); } catch (Illuminate\Http\Client\ConnectionException $error) { $failed = true; }
checkInstagram($failed && $calls===1 && $p->downloadWaits===[], 'Ambiguous transport failure must propagate without replay');
echo "PASS: Instagram media-download retry preservation (6 cases)\n";

// Real HTTP client and queue checkpoint protocol, with only the wire responses faked.
class InstagramVisibilityFixture {
    use Inovector\Mixpost\SocialProviders\Meta\Concerns\ManagesInstagramResources;
    public array $values = ['provider_id' => 'fixture-account'];
    protected function resolveApiDomain(): string { return 'https://graph.test'; }
    protected function getAccessToken(): array { return ['access_token' => 'fixture-token']; }
    protected function http(): string { return Http::class; }
    protected function buildResponse($r): SocialProviderResponse {
        return $this->response($r->successful() ? Status::OK : Status::ERROR, $r->json());
    }
    public function child(array $state): SocialProviderResponse {
        return $this->settlePendingCarouselItem($state, 1);
    }
}
function visibilitySequence() {
    Http::swap(new Illuminate\Http\Client\Factory);
    Http::preventStrayRequests();
    return Http::fakeSequence();
}
function resumeStory(SocialProviderResponse $pending): SocialProviderResponse {
    checkInstagram($pending->isPending() && $pending->retryAfter() >= 15, 'Missing container must yield the worker');
    $checkpoint = Inovector\Mixpost\Support\PublishCheckpoint::fromResponse($pending, 1001);
    $restored = Inovector\Mixpost\Support\PublishCheckpoint::fromArray(json_decode(json_encode($checkpoint->toArray()), true));
    checkInstagram($restored->isFor(1001) && !$restored->live, 'Persist the unpublished Story position');
    return (new InstagramVisibilityFixture)->publishPost('', collect([new stdClass]), [
        'type' => 'story', 'resume' => $restored->toProviderState(),
    ]);
}
$id = '17123456789012345';
$missing = ['error' => ['code' => 24, 'error_subcode' => 2207006, 'is_transient' => false,
    'error_user_msg' => 'The media with 17,123,456,789,012,345 cannot be found.']];
$ready = ['id' => $id, 'status_code' => 'FINISHED'];
$p = new InstagramVisibilityFixture;
visibilitySequence()->push($missing, 400)->push(['status_code' => 'IN_PROGRESS'])->push($ready)->push(['id' => 'story']);
$r = resumeStory(resumeStory($p->publishContainer($id)));
checkInstagram($r->id() === 'story' && $r->data['story'], 'Resume a later Story without recreating any media');
checkInstagram(Http::recorded()->map(fn ($pair) => $pair[0]->method())->all() === ['GET','GET','GET','POST'],
    'Poll only until ready');
visibilitySequence()->push($ready)->push($missing, 400)->push($ready)->push(['id' => 'recovered']);
$r = resumeStory($p->publishContainer($id));
checkInstagram($r->id() === 'recovered', 'An explicit rejection is recoverable after rechecking');
foreach (Http::recorded() as $i => [$request]) {
    checkInstagram($i % 2 === 0
        ? $request->method() === 'GET' && parse_url($request->url(), PHP_URL_PATH) === '/'.$id
        : $request->method() === 'POST' && str_ends_with($request->url(), '/media_publish') && $request['creation_id'] === $id,
        'Each attempt must recheck then publish only the original ID');
}
visibilitySequence()->push($ready)->push($missing, 400)->push(['status_code'=>'IN_PROGRESS'])->push($ready)->push($missing, 400);
$r = resumeStory(resumeStory($p->publishContainer($id)));
checkInstagram($r->hasError() && $r->context() === $missing, 'At most one repeat publish, even across processing');
foreach (['EXPIRED','PUBLISHED','ERROR','UNKNOWN'] as $terminal) {
    visibilitySequence()->push($ready)->push($missing, 400)->push(['status_code' => $terminal, 'id' => $id]);
    checkInstagram(resumeStory($p->publishContainer($id))->hasError(), 'No publish after '.$terminal);
}
foreach ([['status_code'=>'FINISHED'], ['id'=>'different','status_code'=>'FINISHED']] as $unsafe) {
    visibilitySequence()->push($ready)->push($missing, 400)->push($unsafe);
    checkInstagram(resumeStory($p->publishContainer($id))->hasError(), 'Require positive ID match after rejection');
}
foreach ([[$missing, 500], [$missing + ['id'=>'published'], 400],
    [array_replace_recursive($missing, ['error'=>['error_user_msg'=>'Media 123 missing']]), 400],
    [array_replace_recursive($missing, ['error'=>['code'=>190]]), 400],
    [array_replace_recursive($missing, ['error'=>['error_subcode'=>2207003]]), 400]] as [$body,$status]) {
    visibilitySequence()->push($ready)->push($body, $status);
    checkInstagram($p->publishContainer($id)->hasError(), 'No retry on ambiguous, mismatched or unrelated publish errors');
}
visibilitySequence()->push($ready)->pushFailedConnection();
try {
    $p->publishContainer($id);
    throw new RuntimeException('Lost response must propagate');
} catch (Illuminate\Http\Client\ConnectionException $expected) {}
visibilitySequence()->push($missing, 400)->push($missing, 400)->push($missing, 400)->push($missing, 400);
$r = $p->publishContainer($id);
for ($i=0; $i<3; $i++) { $r = resumeStory($r); }
checkInstagram($r->hasError() && $r->context() === $missing, 'Exhaustion retains the original provider failure');
visibilitySequence()->push($missing, 400)->push($ready);
$state = ['pending_container_id'=>$id, 'container_ids'=>['earlier-child']];
$r = $p->child($state);
checkInstagram($r->isPending() && $r->resumeState()['state'] === $state + ['container_misses'=>1]
    && $p->child($r->resumeState()['state'])->id() === $id, 'Carousel children retain prior IDs');
echo "PASS: Instagram 24/2207006 bounded visibility checks, durable Story resume, duplicate guards and carousel state\n";
