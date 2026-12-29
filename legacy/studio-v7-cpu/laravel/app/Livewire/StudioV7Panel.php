<?php

namespace App\Livewire;

use App\Services\StudioV7;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class StudioV7Panel extends Component
{
    #[Locked]
    public ?string $renderId = null;
    public string $story = '';
    public string $profile = 'draft';
    public bool $demoVoice = true;

    public function boot(): void
    {
        Gate::authorize('use-studio-v7');
    }
    public function mount(): void
    {
        $this->story = file_get_contents(app(StudioV7::class)->tool('contoh/nia.json'));
    }
    public function createRender(StudioV7 $studio): void
    {
        Gate::authorize('use-studio-v7');
        $this->validate(['story'=>'required|string|json|max:65536','profile'=>'in:uji,draft,preview,final']);
        if ($this->renderId && !in_array($studio->status($this->renderId)['status'], ['failed','completed'], true)) {
            return;
        }
        $this->resetErrorBag();
        try {
            $wav = $this->demoVoice ? $studio->tool('contoh/nia.wav') : null;
            $this->renderId = $studio->submit($this->story, $this->profile, $wav);
        } catch (\Throwable $e) {
            report($e);
            $this->addError('story','Periksa format V7, koneksi antrean dan izin penyimpanan. Lihat log Laravel.');
        }
    }
    public function downloadVideo(StudioV7 $studio)
    {
        Gate::authorize('use-studio-v7');
        abort_unless($this->renderId && $studio->status($this->renderId)['status']==='completed',404);
        return response()->download($studio->directory($this->renderId).'/result/video.mp4', 'studio-v7.mp4');
    }
    public function render()
    {
        $info = $this->renderId ? app(StudioV7::class)->status($this->renderId) : [];
        return view('livewire.studio-v7-panel',['info'=>$info]);
    }
}
