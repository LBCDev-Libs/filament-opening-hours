@php
    $add = $getAction($getAddActionName());
    $delete = $getAction($getDeleteActionName());
@endphp

<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div class="fi-sc fi-inline" style="gap: .5rem" role="group" aria-label="{{ $getLabel() }}">
        @foreach ($getItems() as $key => $item)
            @php
                $remove = $delete(['item' => $key]);
            @endphp
            <div
                wire:key="{{ $getStatePath() }}.{{ $key }}.item"
                class="fi-sc fi-inline"
                style="gap: .25rem; flex: 0 1 {{ $inlineItems ? 'auto' : '100%' }}; flex-wrap: nowrap"
            >
                {{ $item->inline()->extraAttributes(['style' => 'gap: .375rem']) }}
                @if ($isDeletable() && $remove->isVisible())
                    {{ $remove }}
                @endif
            </div>
        @endforeach

        @if ($isAddable() && $add->isVisible())
            {{ $add }}
        @endif
    </div>
</x-dynamic-component>
