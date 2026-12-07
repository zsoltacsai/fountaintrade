let context: AudioContext | null = null;

export function playSaleSound(): void {
    if (typeof window === 'undefined') {
        return;
    }

    try {
        const AudioContextClass =
            window.AudioContext ||
            (window as unknown as { webkitAudioContext?: typeof AudioContext })
                .webkitAudioContext;

        if (!AudioContextClass) {
            return;
        }

        context ??= new AudioContextClass();

        const now = context.currentTime;
        const notes = [1318.5, 1760, 2093];

        notes.forEach((frequency, index) => {
            const oscillator = context!.createOscillator();
            const gain = context!.createGain();
            const start = now + index * 0.09;

            oscillator.type = 'triangle';
            oscillator.frequency.setValueAtTime(frequency, start);
            gain.gain.setValueAtTime(0.0001, start);
            gain.gain.exponentialRampToValueAtTime(0.25, start + 0.01);
            gain.gain.exponentialRampToValueAtTime(0.0001, start + 0.28);
            oscillator.connect(gain);
            gain.connect(context!.destination);
            oscillator.start(start);
            oscillator.stop(start + 0.3);
        });
    } catch {
        return;
    }
}
