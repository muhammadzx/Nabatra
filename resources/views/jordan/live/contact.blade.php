@extends('jordan.live.page',['title'=>'Contact us'])
@push('head')
    <link rel="stylesheet" href="{{ asset('jordan/contact.css') }}?v={{ filemtime(public_path('jordan/contact.css')) }}">
@endpush
@section('platform')
<div class="contact-page">
    <div class="contact-heading">
        <h1>Contact us</h1>
        <p>Have a question about your journey? We're here to help.</p>
    </div>
    <div class="contact-grid">
        <section class="contact-card" id="contact-form-panel">
            @if(session('contact_sent'))
                <div class="contact-success" role="status">
                    <span aria-hidden="true">✓</span>
                    <h2>Message sent successfully</h2>
                    <p>Thank you for contacting us. Your message has been received.</p>
                    <div><a class="btn" href="{{ route('home') }}">Back to home</a> <a class="btn secondary" href="{{ route('contact') }}#contact-form-panel">Send another message</a></div>
                </div>
            @else
                <h2>Send us a message</h2>
                <form class="contact-form" method="post" action="{{ route('contact.store') }}">
                    @csrf
                    @foreach([
                        'name'=>['Full name','text',120,trim(auth()->user()?->first_name.' '.auth()->user()?->last_name),'Enter your full name'],
                        'email'=>['Email address','email',255,auth()->user()?->email,'you@example.com'],
                        'subject'=>['Subject','text',180,'','What is your message about?'],
                        'message'=>['Message','textarea',4000,'','How can we help you?'],
                    ] as $field=>[$label,$type,$limit,$default,$placeholder])
                        <div class="contact-field">
                            <label for="contact-{{ $field }}">{{ $label }}</label>
                            @if($type==='textarea')
                                <textarea id="contact-{{ $field }}" name="{{ $field }}" rows="5" maxlength="{{ $limit }}" required placeholder="{{ $placeholder }}" @error($field) aria-invalid="true" aria-describedby="contact-error-{{ $field }}" @enderror>{{ old($field,$default) }}</textarea>
                            @else
                                <input id="contact-{{ $field }}" name="{{ $field }}" type="{{ $type }}" value="{{ old($field,$default) }}" maxlength="{{ $limit }}" required placeholder="{{ $placeholder }}"
                                    @if(in_array($field,['name','email'],true)) autocomplete="{{ $field }}" @endif
                                    @error($field) aria-invalid="true" aria-describedby="contact-error-{{ $field }}" @enderror>
                            @endif
                            @error($field)<p id="contact-error-{{ $field }}" class="contact-error">{{ $message }}</p>@enderror
                        </div>
                    @endforeach
                    <button class="btn" type="submit">Send message</button>
                </form>
                <script>
                    (() => {
                        const form = document.currentScript.previousElementSibling;
                        const button = form.querySelector('button[type=submit]');
                        form.addEventListener('submit', event => {
                            if (button.disabled) { event.preventDefault(); return; }
                            button.disabled = true;
                            button.textContent = 'Sending…';
                        });
                        window.addEventListener('pageshow', () => {
                            button.disabled = false;
                            button.textContent = 'Send message';
                        });
                    })();
                </script>
            @endif
        </section>
        <aside class="contact-card contact-help" aria-label="Support topics">
            <img src="{{ asset('jordan/assets/rum.webp') }}" alt="Desert landscape in Wadi Rum">
            <div>
                <h2>Let's connect</h2>
                <dl>
                    <dt>Bookings & trips</dt><dd>Help with reservations and travel plans.</dd>
                    <dt>Payments & refunds</dt><dd>Questions about your transactions.</dd>
                    <dt>Become a provider</dt><dd>Support for tourism service providers.</dd>
                    <dt>General support</dt><dd>Account and platform assistance.</dd>
                </dl>
            </div>
        </aside>
    </div>
</div>
@endsection
