<dialog id="community-compose" class="community-compose" aria-labelledby="community-compose-title">
    <form action="{{ route('community.store') }}" method="POST" enctype="multipart/form-data">
        @csrf
        <header class="community-compose__header">
            <h2 id="community-compose-title">Create post</h2>
            <button class="community-compose__close" type="button" data-close-composer aria-label="Close">×</button>
        </header>
        <div class="community-compose__body">
            <div class="post-meta">
                <span class="community-post__avatar" aria-hidden="true">{{ mb_substr(auth()->user()->first_name, 0, 1) }}</span>
                <div>
                    <strong>{{ auth()->user()->first_name }} {{ auth()->user()->last_name }}</strong>
                    <div class="community-post__meta">Public post</div>
                </div>
            </div>
            <label>Title
                <input name="title" placeholder="Give your experience a title" maxlength="120" required dir="auto" aria-describedby="compose-title-error">
                <span class="community-compose__error" id="compose-title-error" data-field-error="title" hidden></span>
            </label>
            <label>Description
                <textarea name="content" placeholder="Share your experience in Jordan…" rows="4" maxlength="1500" required dir="auto" aria-describedby="compose-content-error"></textarea>
                <span class="community-compose__error" id="compose-content-error" data-field-error="content" hidden></span>
            </label>
            <label>Post type
                <select name="post_type" aria-describedby="compose-type-error">
                    <option value="experience">Experience</option>
                    <option value="question">Question</option>
                    <option value="discussion">Discussion</option>
                    @if(auth()->user()->role === 'provider' && auth()->user()->providerProfile?->verification_status === 'approved')
                        <option value="promotional">Provider promotion</option>
                    @endif
                </select>
                <span class="community-compose__error" id="compose-type-error" data-field-error="post_type" hidden></span>
            </label>
            <label>Destination (optional)
                <select name="destination_id" aria-describedby="compose-destination-error">
                    <option value="">Select a destination</option>
                    @foreach($places as $place)
                        <option value="{{ $place->id }}" @selected((int) ($filters['destination'] ?? 0) === $place->id)>{{ $place->name }}</option>
                    @endforeach
                </select>
                <span class="community-compose__error" id="compose-destination-error" data-field-error="destination_id" hidden></span>
            </label>
            <div class="community-compose__photos" data-photo-zone>
                <input type="file" accept="image/jpeg,image/png,image/webp" multiple data-photo-input hidden>
                <p data-photo-count role="status" hidden></p>
                <div class="community-compose__thumbnails" data-photo-preview hidden></div>
                <button class="community-compose__upload" type="button" data-add-photos aria-describedby="compose-photo-error">
                    <strong data-photo-button-label>Click to upload photos</strong>
                    <span data-photo-hint>or drag and drop · JPG, PNG, WEBP</span>
                </button>
                <span class="community-compose__error" id="compose-photo-error" data-field-error="images" hidden></span>
            </div>
            <p class="community-compose__error" data-compose-error role="alert" hidden></p>
        </div>
        <footer class="community-compose__footer">
            <button class="btn secondary" type="button" data-close-composer>Cancel</button>
            <button class="btn community-compose__publish" type="submit" disabled>
                <span class="community-compose__spinner" aria-hidden="true" hidden></span>
                <span data-publish-label>Publish post</span>
            </button>
        </footer>
    </form>
</dialog>
