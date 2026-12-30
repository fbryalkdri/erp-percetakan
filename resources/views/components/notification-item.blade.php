@props(['item'])
<li class="notification-item {{ $item['read'] ? '' : 'is-unread' }}" data-notification-id="{{ $item['id'] }}">
    <div class="notification-item-heading"><span data-notification-category>{{ $item['category'] }}</span><span class="notification-read-label" data-notification-read-label>{{ $item['read'] ? 'Sudah dibaca' : 'Baru' }}</span></div>
    <a class="notification-title" href="{{ $item['url'] }}" data-notification-title>{{ $item['title'] }}</a>
    <p class="notification-body" data-notification-body>{{ $item['body'] }}</p>
    <p class="notification-timing {{ $item['level'] }}" data-notification-caption>{{ $item['caption'] }}</p>
    <div class="notification-item-footer"><span data-notification-date>{{ $item['date_label'] }}</span>
        <form method="POST" action="{{ $item['read_url'] }}" data-notification-form @if($item['read']) hidden @endif>
            @csrf @method('PATCH')<button type="submit" class="notification-read">Tandai dibaca</button>
        </form>
    </div>
</li>
