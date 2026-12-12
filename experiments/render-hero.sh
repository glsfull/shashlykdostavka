#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/.."
skewers=${1:?Pass absolute paths to the skewering, grill and packaging stills}
grill=${2:?Pass the grill still}
packing=${3:?Pass the packaging still}
ffmpeg_bin=${FFMPEG:-ffmpeg}

"$ffmpeg_bin" -hide_banner -loglevel warning -y -i "$grill" \
    -vf scale=1280:720:flags=lanczos -frames:v 1 -c:v libwebp -quality 83 public/assets/hero-grill.webp

"$ffmpeg_bin" -hide_banner -loglevel warning -y -filter_complex_threads 2 \
    -i "$skewers" -i "$grill" -i "$packing" \
    -filter_complex "
        [0:v]scale=2560:1440,zoompan=z='1.02+0.08*(1-cos(on*PI/107))/2':x='(iw-iw/zoom)*0.66':y='(ih-ih/zoom)*0.49':d=108:s=1280x720:fps=24,format=yuv420p[prep];
        [1:v]scale=2560:1440,zoompan=z='1.10-0.09*(1-cos(on*PI/107))/2':x='(iw-iw/zoom)*0.70':y='(ih-ih/zoom)*0.54':d=108:s=1280x720:fps=24,format=yuv420p[grill];
        [2:v]scale=2560:1440,zoompan=z='1.01+0.07*(1-cos(on*PI/107))/2':x='(iw-iw/zoom)*0.64':y='(ih-ih/zoom)*0.46':d=108:s=1280x720:fps=24,format=yuv420p[pack];
        [prep][grill]xfade=transition=fade:duration=0.375:offset=4.125[first];
        [first][pack]xfade=transition=fade:duration=0.375:offset=8.25,format=yuv420p[out]" \
    -map '[out]' -an -t 12.75 -c:v libvpx-vp9 -crf 28 -b:v 0 -threads 2 -row-mt 1 -cpu-used 4 \
    public/assets/mangal-hero.webm
