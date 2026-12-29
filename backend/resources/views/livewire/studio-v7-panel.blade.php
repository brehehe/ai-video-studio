<section style="padding:1.25rem;border-radius:1rem;background:#f3f8f7;color:#123a3d;max-width:55rem">
    <h2 style="font-weight:700;font-size:1.3rem;">Animasi 3D · Studio V7</h2>
    <p>Render CPU lokal. Proyek V6 tetap tersimpan terpisah.</p>
    <form wire:submit="createRender">
        <label style="display:block;margin-top:1rem">Cerita JSON versi 7
            <textarea rows="12" wire:model="story" spellcheck="false" style="width:100%;display:block;font:14px monospace;background:white;padding:.75rem;"></textarea>
        </label>
        @error('story') <p role="alert" style="color:#a23425">{{ $message }}</p> @enderror
        <label>Profil
            <select wire:model="profile" style="padding:.5rem;background:white">
                <option value="uji">Uji · 144 × 256</option><option value="draft">Draf · 270 × 480</option>
                <option value="preview">Pratinjau · 360 × 640</option><option value="final">Final · 720 × 1280</option>
            </select>
        </label>
        <label style="display:block;margin:.85rem 0;"><input type="checkbox" wire:model="demoVoice"> Gunakan suara demo Nia 8 detik. Matikan untuk cerita lain.</label>
        @if (!$info || in_array($info['status'],['failed','completed'],true))
            <button type="submit" wire:loading.attr="disabled" style="padding:.65rem 1rem;border-radius:.6rem;background:#095d57;color:white;">Mulai render</button>
        @endif
    </form>
    @if ($info)
        <div @if (!in_array($info['status'],['completed','failed'],true)) wire:poll.5s @endif aria-live="polite">
            <small>{{ $renderId }}</small>
            <p>{{ ['queued'=>'Menunggu worker','running'=>'Dimulai','preparing'=>'Menyiapkan audio','rendering'=>'Merender','encoding'=>'Menyusun MP4','completed'=>'Selesai','failed'=>'Gagal. Periksa log worker.'][$info['status']] ?? 'Memeriksa' }}</p>
            @if (isset($info['frames_unique']))
                <progress value="{{ $info['done'] }}" max="{{ $info['frames_unique'] }}"></progress>
                {{ $info['done'] }} / {{ $info['frames_unique'] }} frame
            @endif
            @if ($info['status']==='completed')
                <button type="button" wire:click="downloadVideo" style="text-decoration:underline">Unduh MP4</button>
            @endif
        </div>
    @endif
</section>
