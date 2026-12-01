{{-- Statamic 6 embeds this view as HTML and strips <style> blocks, hence inline styles. --}}
@php
    $cell = 'text-align:left;padding:10px 12px;border-bottom:1px solid rgba(127,127,127,.25);vertical-align:top;';
    $head = $cell.'font-weight:600;font-size:12px;text-transform:uppercase;letter-spacing:.03em;opacity:.7;';
    $badge = 'display:inline-block;padding:2px 10px;border-radius:999px;font-size:12px;font-weight:600;white-space:nowrap;';
    $green = $badge.'background:#e3f6e8;color:#17692f;';
    $amber = $badge.'background:#fff4d6;color:#7a5300;';
    $red = $badge.'background:#fdecec;color:#8a1c1c;';
    $grey = $badge.'background:rgba(127,127,127,.15);';
    $hint = 'display:block;margin-top:4px;font-size:12px;opacity:.75;';
    $button = 'padding:6px 12px;border-radius:6px;border:1px solid rgba(127,127,127,.4);background:transparent;color:inherit;cursor:pointer;font:inherit;white-space:nowrap;';
@endphp

<div style="font-size:14px;">
    <p style="margin:0 0 16px;opacity:.8;">
        {{ __('flipbook::messages.intro') }}
    </p>

    @if (session('success'))
        <div role="status" style="padding:12px 16px;border-radius:6px;margin-bottom:16px;background:#e3f6e8;color:#17692f;">{{ session('success') }}</div>
    @endif

    @unless ($tools_ok)
        <div role="alert" style="padding:12px 16px;border-radius:6px;margin-bottom:16px;background:#fdecec;color:#8a1c1c;">
            {{ __('flipbook::messages.tools_missing') }}
        </div>
    @endunless

    @if ($flipbooks->isEmpty())
        <p>{{ __('flipbook::messages.empty') }}</p>
    @else
        <table style="width:100%;border-collapse:collapse;">
            <thead>
                <tr>
                    <th style="{{ $head }}">{{ __('flipbook::messages.file') }}</th>
                    <th style="{{ $head }}">{{ __('flipbook::messages.status') }}</th>
                    <th style="{{ $head }}">{{ __('flipbook::messages.pages') }}</th>
                    <th style="{{ $head }}">{{ __('flipbook::messages.accessibility') }}</th>
                    <th style="{{ $head }}"><span style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);">{{ __('flipbook::messages.action') }}</span></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($flipbooks as $fb)
                    <tr>
                        <td style="{{ $cell }}">
                            <a href="{{ $fb['edit_url'] }}" style="font-weight:600;">{{ $fb['name'] }}</a>
                            <span style="{{ $hint }}">{{ __('flipbook::messages.container', ['name' => $fb['container']]) }}</span>
                        </td>
                        <td style="{{ $cell }}">
                            @switch($fb['state'])
                                @case('ready') <span style="{{ $green }}">{{ __('flipbook::messages.ready') }}</span> @break
                                @case('processing') <span style="{{ $amber }}">{{ __('flipbook::messages.processing', ['progress' => $fb['progress'], 'total' => $fb['total'] ?? '…']) }}</span> @break
                                @case('queued') <span style="{{ $amber }}">{{ __('flipbook::messages.queued') }}</span> @break
                                @case('outdated') <span style="{{ $amber }}">{{ __('flipbook::messages.outdated') }}</span><span style="{{ $hint }}">{{ __($background ? 'flipbook::messages.update_on_view' : 'flipbook::messages.update_manually') }}</span> @break
                                @case('interrupted') <span style="{{ $red }}">{{ __('flipbook::messages.interrupted') }}</span><span style="{{ $hint }}">{{ __($background ? 'flipbook::messages.update_on_view' : 'flipbook::messages.update_manually') }}</span> @break
                                @case('failed') <span style="{{ $red }}">{{ __('flipbook::messages.failed') }}</span><span style="{{ $hint }}color:#8a1c1c;opacity:1;">{{ __($fb['error']) }}</span> @break
                                @default <span style="{{ $grey }}">{{ __('flipbook::messages.none') }}</span>
                            @endswitch
                        </td>
                        <td style="{{ $cell }}">{{ $fb['pages'] ?? '–' }}</td>
                        <td style="{{ $cell }}">
                            @if ($fb['tagged'] === true)
                                {{ __('flipbook::messages.tagged') }}
                            @elseif ($fb['tagged'] === false)
                                {{ __('flipbook::messages.untagged') }}
                                <span style="{{ $hint }}">{{ __('flipbook::messages.untagged_hint') }}</span>
                            @else
                                –
                            @endif
                        </td>
                        <td style="{{ $cell }}text-align:right;">
                            <form method="POST" action="{{ $action }}">
                                @csrf
                                <input type="hidden" name="asset" value="{{ $fb['id'] }}">
                                <button type="submit" style="{{ $button }}">{{ __('flipbook::messages.regenerate') }}</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
