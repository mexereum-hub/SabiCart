@php
    $stateLabels = [
        'done' => 'Done',
        'current' => 'Next step',
        'waiting' => 'In review',
        'attention' => 'Needs attention',
        'todo' => 'Locked',
    ];
@endphp
<section class="setup-progress" aria-labelledby="setup-progress-title">
    <div class="section-head">
        <div>
            <h2 id="setup-progress-title">Setup progress</h2>
            <p>Activate your account, complete your store profile, pass verification and set up billing.</p>
        </div>
    </div>
    <ol class="setup-steps">
        @foreach ($steps as $step)
            <li class="setup-step is-{{ $step['state'] }}">
                <div class="setup-step-main">
                    <strong>{{ $step['label'] }}</strong>
                    <span>{{ $step['detail'] }}</span>
                    @if ($step['owner'])
                        <small
                            >Next action: {{ $step['owner'] === 'platform' ? 'the SabiCart team' : 'you' }}
                            @if ($step['href'])
                                —
                                <a href="{{ $step['href'] }}">go there</a>
                            @endif
                        </small>
                    @endif
                </div>
                <span
                    class="badge"
                    >{{ $stateLabels[$step['state']] ?? $step['state'] }}</span
                >
            </li>
        @endforeach
    </ol>
</section>
