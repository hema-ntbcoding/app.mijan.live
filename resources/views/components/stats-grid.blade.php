{{-- Stats cards: swipeable horizontal row on mobile, auto-fit grid (min 250px per card) on larger screens --}}
<div {{ $attributes->merge(['class' => 'flex w-full gap-3.5 overflow-x-auto px-0.5 pb-2 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden [&>*]:min-w-[250px] [&>*]:w-[82vw] [&>*]:max-w-[20rem] [&>*]:shrink-0 sm:grid sm:grid-cols-[repeat(auto-fit,minmax(250px,1fr))] sm:overflow-visible sm:px-0 sm:pb-0 sm:[&>*]:w-auto sm:[&>*]:min-w-[250px] sm:[&>*]:max-w-none']) }}>
    {{ $slot }}
</div>