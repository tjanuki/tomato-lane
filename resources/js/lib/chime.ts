/** Two rising tones. Browsers allow sound only after the page was clicked. */
let audio: AudioContext | null = null;

export function unlockChime() {
    audio ??= new AudioContext();
    void audio.resume();
}

export function canChime(): boolean {
    return audio?.state === 'running';
}

export function chime() {
    if (!canChime()) {
        return;
    }

    [660, 880].forEach((frequency, index) => {
        const start = audio!.currentTime + index * 0.28;
        const tone = audio!.createOscillator();
        const volume = audio!.createGain();

        tone.frequency.value = frequency;
        volume.gain.setValueAtTime(0.0001, start);
        volume.gain.exponentialRampToValueAtTime(0.3, start + 0.02);
        volume.gain.exponentialRampToValueAtTime(0.0001, start + 0.5);

        tone.connect(volume).connect(audio!.destination);
        tone.start(start);
        tone.stop(start + 0.5);
    });
}
