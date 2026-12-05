@if(in_array($listing->slug, config('setup_service.slugs', []), true))
  <div id="setup" style="background:var(--surface); border:1px solid var(--line-strong); border-radius:14px; padding:16px; margin-top:14px; scroll-margin-top:90px;">
    <h2 style="font-size:1.05rem; font-weight:700; margin:0 0 6px;">We customise it and put it online</h2>
    <p style="font-size:.84rem; color:var(--ink-soft); margin:0 0 4px;">This template with your name, texts and photos, published for you.</p>
    <p style="font-weight:800; margin:0 0 12px;">{{ config('setup_service.price') }} <span style="font-weight:400; font-size:.78rem; color:var(--ink-faint);">one-off. Nothing to pay now.</span></p>

    @if(session('setup_success'))
      <p role="status" style="font-size:.84rem; color:var(--signal); margin:0;">{{ session('setup_success') }}</p>
    @else
      @if(session('setup_error'))
        <p role="alert" style="font-size:.8rem; color:#b3313e; margin:0 0 10px;">{{ session('setup_error') }}</p>
      @endif
      @if($errors->setup->any())
        <p role="alert" style="font-size:.8rem; color:#b3313e; margin:0 0 10px;">{{ $errors->setup->first() }}</p>
      @endif
      <form method="POST" action="{{ route('marketplace.setup.request', $listing) }}" style="display:flex; flex-direction:column; gap:8px;">
        @csrf
        <input type="text" name="website" tabindex="-1" autocomplete="off" aria-hidden="true" style="position:absolute; left:-9999px;">
        @foreach([
            'business' => ['Your business', 'e.g. a cafe, flower shop', 120],
            'contact' => ['Contact', 'Email, phone or Telegram', 160],
            'deadline' => ['When do you need it?', 'e.g. in two weeks', 80],
        ] as $name => [$label, $hint, $max])
          <label style="font-size:.78rem; font-weight:700; color:var(--ink-soft);">{{ $label }}
            <input type="text" name="{{ $name }}" value="{{ old($name) }}" placeholder="{{ $hint }}" maxlength="{{ $max }}" required
                   style="display:block; width:100%; margin-top:3px; padding:7px 10px; border:1.5px solid var(--line); border-radius:8px; font:inherit; font-weight:400; background:var(--surface); color:var(--ink);">
          </label>
        @endforeach
        <button type="submit" class="buy-btn">Request setup</button>
      </form>
    @endif
  </div>
@endif
