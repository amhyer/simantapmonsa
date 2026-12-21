@if ($paginator->hasPages())
    <nav class="simantap-pagination pagination" role="navigation" aria-label="Navigasi Halaman">
        @if (method_exists($paginator, 'firstItem') && method_exists($paginator, 'total'))
            <div class="simantap-pagination-info">
                Menampilkan <strong>{{ $paginator->firstItem() ?? 0 }}</strong>–<strong>{{ $paginator->lastItem() ?? 0 }}</strong>
                dari <strong>{{ $paginator->total() }}</strong> data
            </div>
        @endif

        <ul class="simantap-pagination-list">
            {{-- Tombol Sebelumnya --}}
            @if ($paginator->onFirstPage())
                <li>
                    <span class="simantap-page-link is-disabled" aria-disabled="true" aria-label="Halaman sebelumnya">
                        <i class="fas fa-chevron-left" aria-hidden="true"></i>
                    </span>
                </li>
            @else
                <li>
                    <a class="simantap-page-link" href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Halaman sebelumnya">
                        <i class="fas fa-chevron-left" aria-hidden="true"></i>
                    </a>
                </li>
            @endif

            {{-- Elemen Nomor Halaman --}}
            @if (isset($elements) && is_array($elements))
                @foreach ($elements as $element)
                    @if (is_string($element))
                        <li><span class="simantap-page-dots" aria-disabled="true">{{ $element }}</span></li>
                    @endif

                    @if (is_array($element))
                        @foreach ($element as $page => $url)
                            @if ($page == $paginator->currentPage())
                                <li>
                                    <span class="simantap-page-link is-active" aria-current="page">{{ $page }}</span>
                                </li>
                            @else
                                <li>
                                    <a class="simantap-page-link" href="{{ $url }}" aria-label="Halaman {{ $page }}">{{ $page }}</a>
                                </li>
                            @endif
                        @endforeach
                    @endif
                @endforeach
            @endif

            {{-- Tombol Berikutnya --}}
            @if ($paginator->hasMorePages())
                <li>
                    <a class="simantap-page-link" href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Halaman berikutnya">
                        <i class="fas fa-chevron-right" aria-hidden="true"></i>
                    </a>
                </li>
            @else
                <li>
                    <span class="simantap-page-link is-disabled" aria-disabled="true" aria-label="Halaman berikutnya">
                        <i class="fas fa-chevron-right" aria-hidden="true"></i>
                    </span>
                </li>
            @endif
        </ul>
    </nav>
@endif
