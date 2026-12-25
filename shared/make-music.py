"""Makes the three short tunes under the reels. They are written here, note by note, so nobody else has rights in them.

Run it only to change a tune: python3 shared/make-music.py web/resources/sound   (needs numpy and ffmpeg)
"""
import subprocess
import sys

import numpy as np

RATE, LONG = 44100, 20.0
NOTE = {name: at for at, name in enumerate('C C# D D# E F F# G G# A A# B'.split())}


def pitch(name):
    return 440.0 * 2 ** ((NOTE[name[:-1]] + 12 * int(name[-1]) - 57) / 12)


def pluck(freq, long, bright):
    at = np.arange(int(RATE * long)) / RATE
    tone = sum(np.sin(2 * np.pi * freq * k * at) * (bright ** (k - 1)) * np.exp(-at * (2.2 + 1.3 * k)) for k in range(1, 7))
    return tone * np.minimum(1, at / 0.006)


def pad(freqs, long):
    at = np.arange(int(RATE * long)) / RATE
    tone = sum(np.sin(2 * np.pi * f * d * at) for f in freqs for d in (0.997, 1.0, 1.003)) / (3 * len(freqs))
    return tone * np.minimum(1, at / 0.7) * np.minimum(1, (long - at) / 0.7)


def make(beat, chords, steps, bright, kick):
    out = np.zeros(int(RATE * (LONG + 3)))

    def put(sound, when, loud):
        start = int(when * RATE)
        out[start:start + len(sound)] += loud * sound[:max(0, len(out) - start)]

    bar, when, turn = beat * 4, 0.0, 0
    while when < LONG:
        notes = [pitch(one) for one in chords[turn % len(chords)].split()]
        put(pad(notes, bar + 0.7), when, 0.20)
        put(pluck(notes[0] / 2, 1.6, 0.35), when, 0.30)
        for at, step in enumerate(steps):
            if step != '.':
                put(pluck(notes[int(step) % len(notes)] * (2 if int(step) >= len(notes) else 1), 1.3, bright), when + at * bar / len(steps), 0.17)
        for at in range(4 if kick else 0):
            t = np.arange(int(RATE * 0.18)) / RATE
            put(np.sin(2 * np.pi * (48 * t + 5 * (1 - np.exp(-t * 32)))) * np.exp(-t * 20), when + at * beat, 0.32)
        when, turn = when + bar, turn + 1
    for late, loud in ((0.21, 0.24), (0.37, 0.14)):
        gap = int(late * RATE)
        out[gap:] += loud * out[:-gap]
    out = out[:int(RATE * LONG)]
    return np.tanh(out / np.abs(out).max() * 1.2) * 0.75


TUNES = {
    'bright': make(0.5, ['C4 E4 G4 B4', 'A3 C4 E4 G4', 'F3 A3 C4 E4', 'G3 B3 D4 E4'], '0213.243', 0.42, True),
    'warm': make(0.72, ['F3 A3 C4 E4', 'C4 E4 G4 B4', 'D4 F4 A4 C5', 'A#3 D4 F4 A4'], '0.2.1.3.', 0.30, False),
    'proud': make(0.58, ['D4 F#4 A4 C#5', 'B3 D4 F#4 A4', 'G3 B3 D4 F#4', 'A3 C#4 E4 F#4'], '01234321', 0.40, True),
}

for name, sound in TUNES.items():
    raw = (np.clip(sound, -1, 1) * 32767).astype('<i2').tobytes()
    subprocess.run(['ffmpeg', '-y', '-loglevel', 'error', '-f', 's16le', '-ar', str(RATE), '-ac', '1', '-i', '-', '-c:a', 'aac', '-b:a', '96k', '-map_metadata', '-1', f'{sys.argv[1]}/{name}.m4a'], input=raw, check=True)
