{{-- Pagination SKKW: latar putih keabu-abuan, teks biru, halaman aktif biru penuh (tanpa mode gelap) --}}
@if ($paginator->hasPages())
    @php
        $item = 'inline-flex items-center justify-center min-w-[2.5rem] h-10 px-3 text-sm font-medium border-r border-slate-200 last:border-r-0 transition';
        $link = $item.' text-blue-600 hover:bg-blue-50';
        $disabled = $item.' text-slate-300 cursor-default';
    @endphp

    <nav role="navigation" aria-label="Navigasi halaman" class="flex items-center justify-between gap-3">
        <p class="hidden sm:block text-sm text-slate-500">
            Menampilkan <span class="font-medium text-slate-700">{{ $paginator->firstItem() }}</span>–<span class="font-medium text-slate-700">{{ $paginator->lastItem() }}</span>
            dari <span class="font-medium text-slate-700">{{ $paginator->total() }}</span> data
        </p>

        <div class="inline-flex overflow-hidden rounded-lg border border-slate-200 bg-slate-50 shadow-sm">
            {{-- Sebelumnya --}}
            @if ($paginator->onFirstPage())
                <span class="{{ $disabled }}" aria-disabled="true" aria-label="Sebelumnya">‹</span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="{{ $link }}" aria-label="Sebelumnya">‹</a>
            @endif

            {{-- Nomor halaman --}}
            @foreach ($elements as $element)
                @if (is_string($element))
                    <span class="{{ $disabled }}" aria-disabled="true">{{ $element }}</span>
                @endif

                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <span aria-current="page" class="{{ $item }} bg-blue-600 text-white font-semibold">{{ $page }}</span>
                        @else
                            <a href="{{ $url }}" class="{{ $link }}" aria-label="Halaman {{ $page }}">{{ $page }}</a>
                        @endif
                    @endforeach
                @endif
            @endforeach

            {{-- Berikutnya --}}
            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="{{ $link }}" aria-label="Berikutnya">›</a>
            @else
                <span class="{{ $disabled }}" aria-disabled="true" aria-label="Berikutnya">›</span>
            @endif
        </div>
    </nav>
@endif
