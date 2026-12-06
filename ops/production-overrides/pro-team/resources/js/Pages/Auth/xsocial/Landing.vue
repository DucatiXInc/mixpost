<script setup>
import './landing.css'
</script>

<!--
  The X Social home page below the sign-in hero: the "Social-Home" board from the Backlot design canvas
  (Dec 5, 2026), built as is. Product sections, the invite-only close with Request access (the
  www.ducatix.com/backlot form, xSocial ticked), and the Backlot footer: "xSocial is part of Backlot"
  with the release flow, Post it marked. Shown by Layout.vue on the sign-in page only. Styles:
  ./landing.css, scoped under .lp.
-->
<template>
<div class="lp"><div class="sh-w"><section class="sh-sec" aria-labelledby="sh-board">
<div style="display: flex; flex-direction: column; gap: 14px"><p class="sh-ey">One board</p><h2 id="sh-board" class="sh-h2">The whole week, every account</h2><p class="sh-le">Every scheduled post across every connected account, on one calendar and in one queue.</p></div>
<div class="sh-views">
<div style="display: flex; flex-direction: column; gap: 16px">
<div class="sh-card"><h3>Write once</h3><p>One post, with a version for each platform: its own caption, media and limits, checked before it can be scheduled.</p></div>
<div class="sh-card"><h3>Calendar and queue</h3><p>See what goes out and when, by day or week, and move a post to a new slot.</p></div>
<div class="sh-card"><h3>Every account</h3><p>Instagram, X, Threads, Bluesky, Facebook and YouTube, connected once and posted to from the same place.</p></div>
</div>
<figure style="margin: 0; padding: 20px; border: 1px solid color-mix(in srgb, var(--lp-white) 14%, transparent); border-radius: 4px; background: var(--lp-panel); display: flex; flex-direction: column; gap: 14px; min-width: 0">
<div style="display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap">
<div><p style="margin: 0; font: 400 22px/1 'X Social Anton', Impact, sans-serif; text-transform: uppercase">This week</p><p style="margin: 4px 0 0; font-size: 13px; color: color-mix(in srgb, var(--lp-white) 72%, transparent)">Sample calendar</p></div>
<div style="display: flex; border: 1px solid color-mix(in srgb, var(--lp-white) 14%, transparent); border-radius: 4px; overflow: hidden; font: 600 12px/1 'X Social Condensed', 'Arial Narrow', sans-serif; letter-spacing: .16em; text-transform: uppercase">
<span style="padding: 9px 12px; background: var(--lp-social); color: var(--lp-ink)">Calendar</span><span style="padding: 9px 12px; color: color-mix(in srgb, var(--lp-white) 72%, transparent)">Queue</span>
</div>
</div>
<div style="display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 6px; font-size: 13px">

<div style="display: flex; flex-direction: column; gap: 6px; min-width: 0">
<span style="font-weight: 600; padding-bottom: 2px">Mon</span>

<div style="border-radius: 3px; padding: 8px 9px; border: 1px solid color-mix(in srgb, var(--lp-social) 45%, transparent); background: color-mix(in srgb, var(--lp-social) 10%, transparent); display: flex; flex-direction: column; gap: 6px; min-width: 0">
<span style="color: color-mix(in srgb, var(--lp-white) 72%, transparent)">9:00</span>
<span style="font-weight: 600; line-height: 1.25">Episode teaser</span>
<span style="display: flex; flex-wrap: wrap; gap: 4px"><span class="sh-chip">IG</span><span class="sh-chip">X</span><span class="sh-chip">Threads</span></span>
</div>

<div style="border-radius: 3px; padding: 8px 9px; border: 1px solid color-mix(in srgb, var(--lp-social) 45%, transparent); background: color-mix(in srgb, var(--lp-social) 10%, transparent); display: flex; flex-direction: column; gap: 6px; min-width: 0">
<span style="color: color-mix(in srgb, var(--lp-white) 72%, transparent)">18:00</span>
<span style="font-weight: 600; line-height: 1.25">Behind the scenes</span>
<span style="display: flex; flex-wrap: wrap; gap: 4px"><span class="sh-chip">IG</span></span>
</div>

</div>

<div style="display: flex; flex-direction: column; gap: 6px; min-width: 0">
<span style="font-weight: 600; padding-bottom: 2px">Tue</span>

<div style="border-radius: 3px; padding: 8px 9px; border: 1px solid color-mix(in srgb, var(--lp-social) 45%, transparent); background: color-mix(in srgb, var(--lp-social) 10%, transparent); display: flex; flex-direction: column; gap: 6px; min-width: 0">
<span style="color: color-mix(in srgb, var(--lp-white) 72%, transparent)">12:00</span>
<span style="font-weight: 600; line-height: 1.25">New release</span>
<span style="display: flex; flex-wrap: wrap; gap: 4px"><span class="sh-chip">X</span><span class="sh-chip">Bluesky</span></span>
</div>

</div>

<div style="display: flex; flex-direction: column; gap: 6px; min-width: 0">
<span style="font-weight: 600; padding-bottom: 2px">Wed</span>

<div style="border-radius: 3px; padding: 8px 9px; border: 1px solid color-mix(in srgb, var(--lp-social) 45%, transparent); background: color-mix(in srgb, var(--lp-social) 10%, transparent); display: flex; flex-direction: column; gap: 6px; min-width: 0">
<span style="color: color-mix(in srgb, var(--lp-white) 72%, transparent)">10:00</span>
<span style="font-weight: 600; line-height: 1.25">Trailer</span>
<span style="display: flex; flex-wrap: wrap; gap: 4px"><span class="sh-chip">YouTube</span><span class="sh-chip">IG</span><span class="sh-chip">X</span></span>
</div>

<div style="border-radius: 3px; padding: 8px 9px; border: 1px solid color-mix(in srgb, var(--lp-social) 45%, transparent); background: color-mix(in srgb, var(--lp-social) 10%, transparent); display: flex; flex-direction: column; gap: 6px; min-width: 0">
<span style="color: color-mix(in srgb, var(--lp-white) 72%, transparent)">20:00</span>
<span style="font-weight: 600; line-height: 1.25">Story</span>
<span style="display: flex; flex-wrap: wrap; gap: 4px"><span class="sh-chip">IG</span></span>
</div>

</div>

<div style="display: flex; flex-direction: column; gap: 6px; min-width: 0">
<span style="font-weight: 600; padding-bottom: 2px">Thu</span>

<div style="border-radius: 3px; padding: 8px 9px; border: 1px solid color-mix(in srgb, var(--lp-social) 45%, transparent); background: color-mix(in srgb, var(--lp-social) 10%, transparent); display: flex; flex-direction: column; gap: 6px; min-width: 0">
<span style="color: color-mix(in srgb, var(--lp-white) 72%, transparent)">15:00</span>
<span style="font-weight: 600; line-height: 1.25">Event recap</span>
<span style="display: flex; flex-wrap: wrap; gap: 4px"><span class="sh-chip">Facebook</span><span class="sh-chip">IG</span></span>
</div>

</div>

<div style="display: flex; flex-direction: column; gap: 6px; min-width: 0">
<span style="font-weight: 600; padding-bottom: 2px">Fri</span>

<div style="border-radius: 3px; padding: 8px 9px; border: 1px solid color-mix(in srgb, var(--lp-social) 45%, transparent); background: color-mix(in srgb, var(--lp-social) 10%, transparent); display: flex; flex-direction: column; gap: 6px; min-width: 0">
<span style="color: color-mix(in srgb, var(--lp-white) 72%, transparent)">11:00</span>
<span style="font-weight: 600; line-height: 1.25">Weekend drop</span>
<span style="display: flex; flex-wrap: wrap; gap: 4px"><span class="sh-chip">IG</span><span class="sh-chip">X</span><span class="sh-chip">Threads</span><span class="sh-chip">Bluesky</span></span>
</div>

<div style="border-radius: 3px; padding: 8px 9px; border: 1px solid color-mix(in srgb, var(--lp-social) 45%, transparent); background: color-mix(in srgb, var(--lp-social) 10%, transparent); display: flex; flex-direction: column; gap: 6px; min-width: 0">
<span style="color: color-mix(in srgb, var(--lp-white) 72%, transparent)">19:00</span>
<span style="font-weight: 600; line-height: 1.25">Live tonight</span>
<span style="display: flex; flex-wrap: wrap; gap: 4px"><span class="sh-chip">X</span></span>
</div>

</div>

</div>
</figure>
</div>
</section>

<section class="sh-sec" aria-labelledby="sh-built">
<div style="display: flex; flex-direction: column; gap: 14px"><p class="sh-ey">Built for the network</p><h2 id="sh-built" class="sh-h2">Made for how we post</h2></div>
<ul class="sh-grid4" style="list-style: none; margin: 0; padding: 0">
<li class="sh-card"><div class="sh-ill" aria-hidden="true"><div style="display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:6px;height:100%"><span class="sh-tile" style="background:linear-gradient(160deg,#1a6fa8,var(--lp-panel))"></span><span class="sh-tile" style="background:linear-gradient(160deg,#5a1fa8,var(--lp-panel))"><span class="sh-pill g">GIF</span></span><span class="sh-tile" style="background:linear-gradient(160deg,#c98a00,var(--lp-panel))"></span><span class="sh-tile" style="background:linear-gradient(160deg,#0a7d4f,var(--lp-panel))"><span style="font-weight:600">▶ 0:32</span></span><span class="sh-tile" style="background:linear-gradient(160deg,#a8213b,var(--lp-panel))"></span><span class="sh-tile" style="background:linear-gradient(160deg,var(--lp-social),var(--lp-panel))"></span></div></div><h3>Media library</h3><p>Uploads, GIFs and video in one library, with thumbnails, ready to drop into any post.</p></li>
<li class="sh-card"><div class="sh-ill" aria-hidden="true"><div class="sh-row"><span style="flex:1;font-weight:600">Reels · 9:16</span><span class="sh-pill g">✓ Ready</span></div><div class="sh-row"><span style="flex:1;font-weight:600">YouTube · 16:9</span><span class="sh-pill g">✓ Ready</span></div><div class="sh-row"><span style="flex:1;font-weight:600">X · resized</span><span class="sh-pill g">✓ Ready</span></div></div><h3>Video that posts</h3><p>Videos are prepared to each platform’s rules before they go out, so a post doesn’t stall on upload.</p></li>
<li class="sh-card"><div class="sh-ill" aria-hidden="true"><span class="sh-mut" style="">Email · xSocial</span><span style="font-weight:600;font-size:15px">1 post didn’t publish</span><div class="sh-row"><span class="sh-pill r">X</span><span style="color:color-mix(in srgb, var(--lp-white) 72%, transparent)">Weekend drop · media file too large</span></div></div><h3>Failure alerts</h3><p>If a post fails, you get an email that says which ones and why, in plain words.</p></li>
<li class="sh-card"><div class="sh-ill" aria-hidden="true"><span class="sh-mut" style="">Reach · last 7 days</span><div style="display:flex;align-items:flex-end;gap:6px;height:84px"><span style="flex:1;height:38%;border-radius:2px 2px 0 0;background:color-mix(in srgb, var(--lp-social) 35%, transparent)"></span><span style="flex:1;height:52%;border-radius:2px 2px 0 0;background:color-mix(in srgb, var(--lp-social) 35%, transparent)"></span><span style="flex:1;height:44%;border-radius:2px 2px 0 0;background:color-mix(in srgb, var(--lp-social) 35%, transparent)"></span><span style="flex:1;height:70%;border-radius:2px 2px 0 0;background:color-mix(in srgb, var(--lp-social) 35%, transparent)"></span><span style="flex:1;height:61%;border-radius:2px 2px 0 0;background:color-mix(in srgb, var(--lp-social) 35%, transparent)"></span><span style="flex:1;height:86%;border-radius:2px 2px 0 0;background:var(--lp-social)"></span><span style="flex:1;height:74%;border-radius:2px 2px 0 0;background:color-mix(in srgb, var(--lp-social) 35%, transparent)"></span></div></div><h3>Reports</h3><p>Results and audience numbers pulled in from the platforms that share them.</p></li>
<li class="sh-card"><div class="sh-ill" aria-hidden="true"><div style="display:flex;gap:8px;height:100%;align-items:stretch"><span style="flex:1;min-width:0;border-radius:4px;background:linear-gradient(160deg,#1a6fa8,var(--lp-panel));display:flex;flex-direction:column;justify-content:space-between;padding:6px;box-sizing:border-box"><span style="height:2px;background:color-mix(in srgb, var(--lp-white) 60%, transparent);border-radius:1px"></span><span class="sh-pill g">Kept</span></span><span style="flex:1;min-width:0;border-radius:4px;background:linear-gradient(160deg,#5a1fa8,var(--lp-panel));display:flex;flex-direction:column;justify-content:space-between;padding:6px;box-sizing:border-box"><span style="height:2px;background:color-mix(in srgb, var(--lp-white) 60%, transparent);border-radius:1px"></span><span class="sh-pill g">Kept</span></span><span style="flex:1;min-width:0;border-radius:4px;background:linear-gradient(160deg,#c98a00,var(--lp-panel));display:flex;flex-direction:column;justify-content:space-between;padding:6px;box-sizing:border-box"><span style="height:2px;background:color-mix(in srgb, var(--lp-white) 60%, transparent);border-radius:1px"></span><span class="sh-pill g">Kept</span></span></div></div><h3>Stories kept</h3><p>Instagram Stories are saved as they run, so they’re still there after they expire.</p></li>
<li class="sh-card"><div class="sh-ill" aria-hidden="true"><div class="sh-fld"><span style="font-weight:600">Brand A</span><span style="display:flex;gap:2px"><span class="sh-av" style="background:linear-gradient(135deg,var(--lp-social),#1a6fa8)">A</span><span class="sh-av" style="background:linear-gradient(135deg,var(--lp-monitor),#5a1fa8)">K</span><span class="sh-av" style="background:linear-gradient(135deg,var(--lp-backlot),#c98a00)">D</span></span></div><div class="sh-fld" style="border-color:transparent"><span style="color:color-mix(in srgb, var(--lp-white) 72%, transparent)">Creator B</span><span style="display:flex;gap:2px"><span class="sh-av" style="background:linear-gradient(135deg,var(--lp-booking),#0a7d4f)">M</span><span class="sh-av" style="background:linear-gradient(135deg,var(--lp-monitor),#5a1fa8)">K</span></span></div></div><h3>Workspaces</h3><p>A workspace for each brand or creator, with the team that posts for it.</p></li>
<li class="sh-card"><div class="sh-ill" aria-hidden="true"><div class="sh-row"><span style="font-weight:600;flex:1">Weekend drop</span><span class="sh-pill c">#launch</span></div><div class="sh-row"><span style="font-weight:600;flex:1">Trailer</span><span class="sh-pill c">#teaser</span></div><div class="sh-row"><span class="sh-pill ol">Duplicate</span><span class="sh-mut" style="">Copy saved</span></div></div><h3>Tags and duplicates</h3><p>Tag posts to find them later, and duplicate a post to reuse it.</p></li>
<li class="sh-card"><div class="sh-ill" aria-hidden="true"><div class="sh-fld" style="justify-content:center;background:#131314;border-color:#8e918f;color:#e3e3e3"><svg viewBox="0 0 48 48" width="14" height="14"><path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"></path><path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"></path><path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"></path><path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"></path></svg><span style="font-weight:500">Continue with Google</span></div><div style="display:flex;align-items:center;gap:8px;color:color-mix(in srgb, var(--lp-white) 45%, transparent);font:600 10px/1 'X Social Condensed', 'Arial Narrow', sans-serif;letter-spacing:.3em"><span style="flex:1;height:1px;background:color-mix(in srgb, var(--lp-white) 14%, transparent)"></span>OR<span style="flex:1;height:1px;background:color-mix(in srgb, var(--lp-white) 14%, transparent)"></span></div><div class="sh-fld"><span class="sh-mut">Email</span><span style="font-weight:600">you@ducatix.com</span></div></div><h3>Google sign-in</h3><p>Sign in with your Google account, or with an email and password.</p></li>
</ul>
</section>

<section class="sh-sec" aria-labelledby="sh-how">
<div style="display: flex; flex-direction: column; gap: 14px"><p class="sh-ey">How it works</p><h2 id="sh-how" class="sh-h2">From draft to every feed</h2></div>
<ol class="sh-grid3" style="list-style: none; margin: 0; padding: 0">
<li class="sh-card"><div class="sh-ill" aria-hidden="true"><div class="sh-row"><span style="width:6px;height:6px;border-radius:50%;background:var(--lp-social);flex:none"></span><span style="flex:1">Instagram</span><span class="sh-pill c">Connected</span></div><div class="sh-row"><span style="width:6px;height:6px;border-radius:50%;background:var(--lp-social);flex:none"></span><span style="flex:1">X</span><span class="sh-pill c">Connected</span></div><div class="sh-row"><span style="width:6px;height:6px;border-radius:50%;background:var(--lp-social);flex:none"></span><span style="flex:1">YouTube</span><span class="sh-pill c">Connected</span></div></div><span class="sh-n">1</span><h3>Connect accounts</h3><p>Link each brand’s and creator’s accounts to their workspace, once.</p></li>
<li class="sh-card"><div class="sh-ill" aria-hidden="true"><div class="sh-row"><span class="sh-pill ol">IG</span><span class="sh-pill g">X</span><span class="sh-pill ol">Threads</span></div><span style="padding:8px;border:1px solid color-mix(in srgb, var(--lp-white) 14%, transparent);border-radius:3px;color:color-mix(in srgb, var(--lp-white) 72%, transparent);white-space:nowrap;overflow:hidden;text-overflow:ellipsis">Weekend drop: the full set is live Friday…</span><div class="sh-row"><span class="sh-mut" style="flex:1">Fits X</span><span class="sh-mut" style="">212 / 280</span></div></div><span class="sh-n">2</span><h3>Write the post</h3><p>Add the media, pick the accounts, and adjust the version for each platform.</p></li>
<li class="sh-card"><div class="sh-ill" aria-hidden="true"><div class="sh-fld"><span class="sh-mut">Publish</span><span style="font-weight:600">Fri · 11:00</span></div><div class="sh-row"><span class="sh-pill g">✓ IG</span><span class="sh-pill g">✓ X</span><span class="sh-pill g">✓ Threads</span><span class="sh-pill g">✓ Bluesky</span></div><span class="sh-mut" style="">Published everywhere at once</span></div><span class="sh-n">3</span><h3>Schedule it</h3><p>Pick a time or add it to the queue. xSocial publishes it everywhere at once.</p></li>
</ol>
</section>

<section class="sh-sec" aria-labelledby="sh-cta" style="align-items: flex-start; padding-bottom: 104px">
<img src="./brand/xsocial-wordmark.svg" alt="xSocial" style="height: 56px; width: auto; max-width: 100%">
<h2 id="sh-cta" class="sh-h2">Invite only</h2>
<p class="sh-le">xSocial is for Ducati X teams and the creators and brands they post for. Need access? Request it and we’ll be in touch, or ask your Ducati X admin for an invite.</p>
<div style="display: flex; flex-wrap: wrap; gap: 14px"><a class="sh-btn" href="https://www.ducatix.com/backlot?tool=xSocial#request" style="background: var(--lp-social); color: var(--lp-ink)">Request access</a><a class="sh-btn" href="#signin" style="border: 1px solid color-mix(in srgb, var(--lp-white) 30%, transparent); color: var(--lp-white)">Sign in</a></div>
</section>

</div><footer style="border-top: 1px solid color-mix(in srgb, var(--lp-white) 8%, transparent)">
<div class="sh-w" style="display: flex; flex-direction: column; gap: 32px; padding-top: 64px; padding-bottom: 56px">
<div style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: flex-end; gap: 20px">
<div style="display: flex; flex-direction: column; gap: 14px; max-width: 960px; min-width: 0">

<h2 style="margin: 0; display: flex; flex-wrap: wrap; align-items: center; gap: 10px 18px; font: 400 clamp(36px,4.4vw,56px)/.95 'X Social Anton', Impact, sans-serif; text-transform: uppercase; letter-spacing: .01em"><img src="./brand/xsocial-wordmark.svg" alt="xSocial" style="height: .86em; width: auto; max-width: 100%"><span style="white-space: nowrap">is part of <span style="color: var(--lp-backlot)">Backlot</span></span></h2>
<p style="margin: 0; max-width: 680px; font-size: 17px; color: color-mix(in srgb, var(--lp-white) 72%, transparent)">Backlot is the Ducati X family of apps for creators and studios. Each one handles a step of a release, from booking the shoot to proving it to sponsors.</p>
</div>
<a href="https://www.ducatix.com/backlot" style="display: inline-flex; align-items: center; min-height: 44px; font: 700 15px/1 'X Social Condensed', 'Arial Narrow', sans-serif; letter-spacing: .2em; text-transform: uppercase; text-decoration: none; color: var(--lp-backlot)">Visit Backlot →</a>
</div>
<div style="display: flex; flex-direction: column; gap: 0">
<div class="bk-bar" aria-hidden="true"><span style="background: var(--lp-booking)"></span><span style="background: var(--lp-assembler)"></span><span style="background: var(--lp-social)"></span><span style="background: var(--lp-blue); opacity: .6"></span><span style="background: var(--lp-monitor)"></span></div>
<ol class="bk-flow" style="border-top-left-radius: 0; border-top-right-radius: 0">
<li><span class="n" style="color: var(--lp-booking)">01</span><h3>Book it</h3><p>Lock in the shoot: who, where and when, with no double-booked rooms or creators.</p><span class="in"><img src="./brand/xbooking-wordmark.svg" alt="xBooking" style="height: 28px; width: auto; max-width: 100%"></span></li>
<li><span class="n" style="color: var(--lp-assembler)">02</span><h3>Build it</h3><p>Drop in the finished video and get every asset the release needs, with creators tagged.</p><span class="in"><img src="./brand/xassembler-wordmark.svg" alt="xAssembler" style="height: 28px; width: auto; max-width: 100%"></span></li>
<li class="here" aria-current="step"><span style="display: flex; justify-content: space-between; align-items: center; gap: 8px"><span class="n" style="color: var(--lp-social)">03</span><em style="font: 600 11px/1.1 'X Social Condensed', 'Arial Narrow', sans-serif; letter-spacing: .16em; text-transform: uppercase; font-style: normal; padding: 4px 7px; border: 1px solid var(--lp-social); border-radius: 2px; color: var(--lp-social)">You’re here</em></span><h3>Post it</h3><p>Schedule the drop across every account, with a version shaped for each platform.</p><span class="in"><img src="./brand/xsocial-wordmark.svg" alt="xSocial" style="height: 28px; width: auto; max-width: 100%"></span></li>
<li><span class="n" style="color: var(--lp-blue)">04</span><h3>Link it</h3><p>Point fans to one link in every bio, so the release is one tap away.</p><span class="in"><img src="./brand/xtap-wordmark.svg" alt="xTap" style="height: 28px; width: auto; max-width: 100%"></span></li>
<li><span class="n" style="color: var(--lp-monitor-text)">05</span><h3>Prove it</h3><p>Track every sponsor mention and report what the campaign delivered.</p><span class="in"><img src="./brand/xmonitor-wordmark.svg" alt="xMonitor" style="height: 28px; width: auto; max-width: 100%"></span></li>
</ol>
</div>
<div style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 16px; padding-top: 24px; border-top: 1px solid color-mix(in srgb, var(--lp-white) 8%, transparent); font-size: 14px; color: color-mix(in srgb, var(--lp-white) 72%, transparent)">
<p style="margin: 0; display: flex; align-items: center; gap: 10px"><span>©</span><img src="./brand/ducati-x.svg" alt="Ducati X" style="height: 16px; width: auto"><span>· Backlot</span></p>
<nav aria-label="Legal" style="display: flex; gap: 16px"><a href="/pages/privacy" style="text-decoration: none">Privacy</a><a href="/pages/terms" style="text-decoration: none">Terms</a><a href="/pages/data-deletion" style="text-decoration: none">Data deletion</a></nav>
</div>
</div>
</footer></div>
</template>
