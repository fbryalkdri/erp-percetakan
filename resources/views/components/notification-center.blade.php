<details class="notification-center" data-notification-center data-feed-url="{{ route('notifications.index') }}">
    <summary class="notification-toggle" aria-label="Notifikasi, {{ $notificationFeed['unread_count'] }} belum dibaca">
        <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg>
        <span class="notification-count" data-notification-count @if($notificationFeed['unread_count'] === 0) hidden @endif>{{ $notificationFeed['unread_count'] > 99 ? '99+' : $notificationFeed['unread_count'] }}</span>
    </summary>
    <section class="notification-popover" aria-labelledby="notification-heading">
        <header class="notification-header">
            <div><h2 id="notification-heading">Pengingat</h2><p data-notification-unread>{{ $notificationFeed['unread_count'] }} belum dibaca</p></div>
            <form method="POST" action="{{ route('notifications.read-all') }}" data-notification-form>
                @csrf @method('PATCH')
                <button class="notification-read-all" type="submit" @disabled($notificationFeed['unread_count'] === 0)>Baca semua</button>
            </form>
        </header>
        <ul class="notification-list" data-notification-list>
            @foreach($notificationFeed['items'] as $item)
                <x-notification-item :item="$item" />
            @endforeach
        </ul>
        <div class="notification-empty" data-notification-empty @if(count($notificationFeed['items']) !== 0) hidden @endif>
            <strong>Belum ada pengingat</strong><p>Agenda terdekat dan pekerjaan yang perlu ditindaklanjuti akan muncul di sini.</p>
        </div>
        <footer class="notification-footer">Pengingat diperbarui otomatis. Mengikuti waktu Jakarta.</footer>
        <p class="notification-error" data-notification-error role="alert" hidden></p>
        <p class="notification-announcement" role="status" aria-live="polite" data-notification-status></p>
    </section>
    <template data-notification-template>
        <x-notification-item :item="['id' => '', 'read' => false, 'category' => '', 'title' => '', 'body' => '', 'caption' => '', 'date_label' => '', 'level' => 'warning', 'url' => '#', 'read_url' => '#']" />
    </template>
</details>
