#!/usr/bin/env node
const { execSync, spawnSync } = require('child_process');
const fs = require('fs');
const path = require('path');
const https = require('https');
const os = require('os');

// ─── Config ───────────────────────────────────────────────────────────────────
const SSH_USER = 'u693315873';
const SSH_HOST = '89.117.188.213';
const SSH_PORT = '65002';
const REMOTE_BLOG_DIR = '/home/u693315873/domains/tracethem.online/public_html/blog';
const SITE_URL = 'https://tracethem.online';

// SSH key: either a file path (local) or a raw private key (GitHub Actions secret)
let SSH_KEY_FILE = null;
function getSshKeyFile() {
  if (SSH_KEY_FILE) return SSH_KEY_FILE;
  if (process.env.SSH_PRIVATE_KEY) {
    // Write raw key from env to a temp file (GitHub Actions)
    const tmp = path.join(os.tmpdir(), 'ht_key');
    fs.writeFileSync(tmp, process.env.SSH_PRIVATE_KEY.replace(/\\n/g, '\n'), { mode: 0o600 });
    SSH_KEY_FILE = tmp;
  } else {
    SSH_KEY_FILE = process.env.SSH_KEY_PATH || 'C:/Users/ADMIN/.ssh/tracethem_hostinger';
  }
  return SSH_KEY_FILE;
}

// ─── Topic Pool ───────────────────────────────────────────────────────────────
const TOPICS = [
  // ── Antarvasna-style raw affair narratives (English) ──────────────────────
  {
    slug: 'bhabhi-affair-tinder-found',
    title: 'My Bhabhi Was on Tinder — And My Bhaiya Had No Idea',
    angle: 'First-person story — younger brother-in-law discovers bhabhi has an active Tinder profile while bhaiya is working in another city. Emotional, morally complex, real. The classic Indian family betrayal. How he decided to tell his bhaiya after verifying silently. Antarvasna-style narrative tone — intimate, confessional, raw — but no explicit sexual acts, just emotional and situational tension.',
    keywords: ['bhabhi affair india', 'bhabhi tinder profile found', 'bhabhi dhoka de rahi hai kaise pata karein', 'bhabhi cheating husband'],
    lang: 'en',
  },
  {
    slug: 'office-affair-wife-colleague-india',
    title: '"Late Meeting" Every Night — My Wife Was Having an Affair With Her Office Colleague',
    angle: 'Husband slowly realizes his wife\'s "office colleague" is more than that. Classic Indian working-couple affair dynamic. Signs — changed phone password, new perfume, cold at home, warm at office. How he found the colleague\'s profile and verified the connection. Raw, real, no judgment — just truth.',
    keywords: ['wife office affair india', 'wife colleague affair kaise pata karein', 'working wife affair india', 'pati ko dhoka diya office mein'],
    lang: 'en',
  },
  {
    slug: 'neighbour-affair-india-story',
    title: 'She Was Having an Affair With the Neighbour — The Whole Colony Knew Except Her Husband',
    angle: 'Classic Indian neighbour affair narrative. Wife meets neighbour when husband is at work. How the neighbourhood knew before the husband. Real-feeling story, intimate details of how affairs work in Indian housing societies. How the husband finally verified digitally.',
    keywords: ['wife neighbour affair india', 'padosi se affair india', 'neighbour affair india story', 'colony mein affair kaise pata kare'],
    lang: 'en',
  },
  {
    slug: 'honeymoon-tinder-active-husband',
    title: 'We Were on Our Honeymoon — His Tinder Was Still Showing "Active Today"',
    angle: 'New bride discovers husband\'s dating app active during honeymoon. The shock of discovering this in what should be the most romantic moment. How she checked without confronting. What happened next. Real Indian marriage reality.',
    keywords: ['husband tinder active honeymoon', 'naya shadi tinder cheating', 'honeymoon mein husband dating app', 'newly married husband dating app india'],
    lang: 'en',
  },
  {
    slug: 'second-marriage-hidden-first-wife-india',
    title: 'He Was Already Married — And His First Wife Was in the Same City',
    angle: 'Woman discovers her fiancé has a living wife from a first marriage that was never disclosed. Second marriage fraud in India. How his digital footprint — Facebook, old LinkedIn, Shaadi profile — revealed the truth. Common fraud in Tier 2 cities.',
    keywords: ['already married fraud india', 'second marriage hidden first wife', 'bigamy india matrimonial fraud', 'shaadi se pehle check karo india'],
    lang: 'en',
  },
  {
    slug: 'sugar-daddy-dating-india-exposed',
    title: 'My Father-in-Law Was on a Sugar Dating App — The Family Secret That Destroyed Everything',
    angle: 'Adult son discovers his father-in-law has an active profile on a sugar dating platform. Family drama, generational hypocrisy. How it was verified silently. The complexity of confronting elders in Indian families.',
    keywords: ['sugar dating india exposed', 'older man dating app india', 'sasur affair india', 'indian man affair app'],
    lang: 'en',
  },
  {
    slug: 'lesbian-affair-india-hidden-marriage',
    title: 'My Wife Was in a Secret Relationship With Her "Best Friend" — What I Found Online',
    angle: 'Husband discovers wife\'s relationship with her female best friend goes beyond friendship. Sensitive, non-judgmental tone. How her digital profiles told the story. The reality of hidden LGBTQ+ relationships within Indian marriages. Compassionate but honest.',
    keywords: ['wife secret relationship india', 'hidden relationship marriage india', 'partner secret life india', 'wife best friend affair india'],
    lang: 'en',
  },
  {
    slug: 'divorce-hidden-assets-india-digital',
    title: 'During Our Divorce He Claimed to Be Broke — His LinkedIn Said He Was a Director at 3 Companies',
    angle: 'Wife discovers husband hiding income and company directorships during divorce proceedings. Digital footprint contradicts sworn financial statements. How Indian women can verify husband\'s real financial status. Very high intent audience — divorce + hidden assets.',
    keywords: ['husband hiding money divorce india', 'check husband assets india', 'divorce hidden income india', 'husband fake poor divorce india'],
    lang: 'en',
  },

  // ── Shameless / Direct (English) ──────────────────────────────────────────
  {
    slug: 'husband-tinder-india-caught',
    title: 'My Husband Was on Tinder While I Was Pregnant — The Truth I Found in 60 Seconds',
    angle: 'wife 7 months pregnant discovers husband actively using Tinder. Raw, emotional first-person story. No filter. Ends with how she verified silently using TraceThem. The ugly truth of modern Indian marriages.',
    keywords: ['husband on tinder india', 'check if husband is on tinder', 'cheating husband india'],
    lang: 'en',
  },
  {
    slug: 'boyfriend-gleeden-affair-india',
    title: 'He Was Calling Me "Jaan" While Messaging Other Women on Gleeden',
    angle: 'girlfriend discovers long-term boyfriend of 3 years has premium Gleeden membership for affairs. Story-driven, raw dialogue, red flags she missed. How she ran a silent check.',
    keywords: ['boyfriend on gleeden india', 'affair app india boyfriend', 'gleeden india check partner'],
    lang: 'en',
  },
  {
    slug: 'shaadi-match-fake-job-income',
    title: 'He Said He Earned ₹2 Lakh/Month — His LinkedIn Told a Different Story',
    angle: 'arranged marriage proposal lies about income and job title on Shaadi.com. Family finds out after running a digital check. Income fraud in matrimonial sites is rampant. Real story.',
    keywords: ['fake income shaadi.com', 'matrimonial profile lies income india', 'verify groom income india'],
    lang: 'en',
  },
  {
    slug: 'wife-dating-apps-india-discovery',
    title: 'I Found My Wife on 3 Dating Apps — After 6 Years of Marriage',
    angle: 'husband discovers wife is active on Tinder, Bumble and Aisle using a slightly different name. Mid-life affair. How Indian men are quietly checking. No judgement, just the truth.',
    keywords: ['wife on dating apps india', 'check wife dating profile india', 'married woman on tinder india'],
    lang: 'en',
  },
  {
    slug: 'nri-groom-double-life-india',
    title: 'The NRI Groom Had a Girlfriend in Canada — Our Family Found Out 3 Days Before the Wedding',
    angle: 'NRI groom had an active relationship abroad while getting engaged in India. Family discovers via digital footprint check. Common NRI marriage fraud in India. What to verify before saying yes.',
    keywords: ['nri groom fraud india', 'nri groom background check', 'verify nri groom before marriage'],
    lang: 'en',
  },
  {
    slug: 'fiance-on-tinder-week-before-wedding',
    title: 'His Tinder Bio Said "Single and Ready" — Our Wedding Was in 7 Days',
    angle: 'bride discovers fiance is still active on Tinder a week before the wedding. Devastation, confrontation, what happened next. Practical guide on pre-wedding digital check.',
    keywords: ['fiance on tinder before wedding', 'partner on dating app before marriage india', 'pre wedding check india'],
    lang: 'en',
  },
  {
    slug: 'employee-fake-degree-india',
    title: 'He Showed a Degree From Delhi University — The University Had No Record of Him',
    angle: 'startup hires employee with fake credentials. How a simple digital check could have saved them. Fake degree fraud in Indian hiring is growing. How to verify before you hire.',
    keywords: ['employee fake degree india', 'verify employee credentials india', 'fake certificate fraud india hiring'],
    lang: 'en',
  },
  {
    slug: 'catfishing-matrimonial-india-real-cases',
    title: 'She Was "Riya, 26, Doctor from Mumbai" — He Was a 45-Year-Old Man in Lucknow',
    angle: 'catfishing on Indian matrimonial sites. Real case narrative. Fake photos, fake profession, fake city. How victims lost money and dignity. How to verify before meeting or trusting anyone.',
    keywords: ['catfishing india matrimonial', 'fake profile matrimonial site india', 'shaadi bharat matrimony fake profiles'],
    lang: 'en',
  },
  {
    slug: 'jamai-hidden-dating-profile-india',
    title: 'Our Jamai Was on Tinder 2 Months After the Wedding — Sasuraal Found Out',
    angle: 'in-laws discover son-in-law has active dating profiles 2 months into marriage. Modern Indian family navigating digital betrayal. What to check before and after marriage.',
    keywords: ['jamai on tinder india', 'check son in law dating app', 'jamai background check india'],
    lang: 'en',
  },
  {
    slug: 'bahu-secret-past-dating-history',
    title: 'The Bahu Everyone Loved Had a Secret — Her Dating History Was All Over the Internet',
    angle: 'family discovers daughter-in-law had extensive online dating past that was misrepresented during rishta talks. No shame in past, but lies are a red flag. How families can quietly verify.',
    keywords: ['bahu background check india', 'verify bahu before marriage', 'daughter in law dating history india'],
    lang: 'en',
  },
  {
    slug: 'love-marriage-partner-secret-tinder',
    title: 'We Were in a "Serious" Relationship for 2 Years — He Never Deleted Tinder',
    angle: 'love relationship where partner maintains active dating profiles throughout. Modern disloyalty patterns. The normalization of keeping "options open." How to verify without asking them.',
    keywords: ['partner still on tinder india', 'boyfriend not deleting dating apps', 'verify serious relationship india'],
    lang: 'en',
  },
  {
    slug: 'self-search-digital-footprint-india',
    title: 'I Searched My Own Name and Found My Old Dating Profiles From 2019 — Still Active',
    angle: 'person discovers their old dating and adult profiles are still indexed and visible. Wipe My Trace pitch. Privacy risks. How stalkers, exes, or future in-laws can find this. Take control.',
    keywords: ['search myself online india', 'old dating profile still active india', 'remove digital footprint india'],
    lang: 'en',
  },
  {
    slug: 'reddit-india-cheating-discovery-stories',
    title: 'Real Reddit Stories From r/india: "I Checked His Phone and Found 4 Active Dating Profiles"',
    angle: 'compilation format of real r/india and r/IndianRelationships posts about digital discovery of cheating. Anonymized but realistic. Add TraceThem as the smarter, non-invasive alternative to phone snooping.',
    keywords: ['reddit india cheating partner', 'r/india infidelity story', 'indian relationship cheating discovered'],
    lang: 'en',
  },
  {
    slug: 'affair-murder-india-news-angle',
    title: 'When the Affair Nobody Knew About Turned Into a Crime — Why India Needs Digital Verification',
    angle: 'news angle — high-profile Indian cases where hidden affairs led to violence or tragedy. Names anonymized. The pattern: nobody knew. The fix: check before you commit emotionally or legally.',
    keywords: ['affair crime india news', 'hidden affair india tragedy', 'verify partner india safety'],
    lang: 'en',
  },
  {
    slug: 'online-dating-india-7-checks',
    title: '7 Things You Must Secretly Check Before Meeting Your Tinder/Bumble Match in India',
    angle: 'practical listicle — safety checks before meeting an online match. Each point ends with how TraceThem makes it easy. Targeted at young urban Indians who date online.',
    keywords: ['tinder date safety check india', 'verify dating match india', 'online dating safety india tips'],
    lang: 'en',
  },

  // ── Pure Hindi (with hinglish_title for OG card) ───────────────────────────
  {
    slug: 'pati-tinder-pe-tha-hindi',
    title: 'पति Tinder पर था — और मुझे 7 महीने बाद पता चला',
    hinglish_title: 'Pati Tinder Par Tha — Mujhe 7 Mahine Baad Pata Chala',
    angle: 'पत्नी की नजरिए से पहले व्यक्ति में कहानी। पति का Tinder profile मिला। भावनात्मक, raw, सच्ची-लगने वाली कहानी। Hindi में पूरा article। TraceThem से चुपके से verify करने का तरीका।',
    keywords: ['पति tinder पर है कैसे पता करें', 'husband tinder check hindi', 'pati ka tinder profile kaise check karein'],
    lang: 'hi',
  },
  {
    slug: 'shaadi-se-pehle-ladke-ki-jaanch-hindi',
    title: 'शादी से पहले लड़के की Digital Life Check क्यों करनी चाहिए — एक जरूरी गाइड',
    hinglish_title: 'Shaadi Se Pehle Ladke Ki Digital Life Check Kyun Karein',
    angle: 'Hindi guide for families doing rishta checks. Why physical background checks are not enough. What digital platforms reveal. Step by step TraceThem usage. Formal Hindi tone, family-friendly but direct.',
    keywords: ['shaadi se pehle background check hindi', 'ladke ki jaanch kaise karein', 'rishta check karne ka tarika'],
    lang: 'hi',
  },
  {
    slug: 'boyfriend-dating-app-par-tha-hindi',
    title: 'मेरा Boyfriend 3 साल से Relationship में था और Gleeden पर भी Active था',
    hinglish_title: 'Mera Boyfriend 3 Saal Se Relationship Mein Tha — Gleeden Par Bhi Active Tha',
    angle: 'Hindi first-person story. Girlfriend discovers long-term boyfriend on affair platform. Emotional, raw Hindi narrative with real dialogues. How she found out using TraceThem.',
    keywords: ['boyfriend gleeden par hai', 'partner dating app par hai kaise pata karein', 'cheating boyfriend hindi'],
    lang: 'hi',
  },
  {
    slug: 'nri-dulha-fraud-hindi',
    title: 'NRI दूल्हा निकला धोखेबाज — शादी से 10 दिन पहले सच सामने आया',
    hinglish_title: 'NRI Dulha Nikla Dhokhebaaz — Shaadi Se 10 Din Pehle Sach Saamne Aaya',
    angle: 'NRI groom fraud in Hindi. Family discovers groom had active dating profiles and possibly another relationship abroad. How they found out. What you should check before agreeing to any rishta.',
    keywords: ['nri dulha fraud hindi', 'nri se shaadi se pehle check karo', 'nri groom verify kaise karein'],
    lang: 'hi',
  },
  {
    slug: 'biwi-dating-app-par-thi-hindi',
    title: 'पत्नी Tinder और Bumble दोनों पर थी — 4 साल की शादी के बाद सच का सामना',
    hinglish_title: 'Patni Tinder aur Bumble Dono Par Thi — 4 Saal Ki Shaadi Ke Baad',
    angle: 'husband discovers wife on multiple dating apps after 4 years of marriage. Hindi emotional narrative. How it destroyed and rebuilt the family. How Indian men can silently verify without confrontation.',
    keywords: ['biwi tinder par hai', 'patni dating app check hindi', 'wife cheating kaise pata karein hindi'],
    lang: 'hi',
  },
  {
    slug: 'jamai-ki-secret-life-hindi',
    title: 'जमाई की Secret Digital Life — ससुराल को शादी के बाद पता चला',
    hinglish_title: 'Jamai Ki Secret Digital Life — Sasural Ko Shaadi Ke Baad Pata Chala',
    angle: 'in-laws discover son-in-law had active dating profiles after marriage. Hindi family drama. What signals they missed. How Indian families can verify jamai ke baare mein before or after marriage.',
    keywords: ['jamai ki jaanch kaise karein', 'son in law tinder hindi', 'shaadi ke baad jamai check'],
    lang: 'hi',
  },
  {
    slug: 'catfishing-matrimonial-hindi',
    title: 'BharatMatrimony पर वो "Doctor" निकला Fraud — असली कहानी',
    hinglish_title: 'BharatMatrimony Par Wo "Doctor" Nikla Fraud — Asli Kahani',
    angle: 'Hindi catfishing story on BharatMatrimony. Fake doctor profile. Family loses money, gets emotionally devastated. How to verify any matrimonial match in 60 seconds before it is too late.',
    keywords: ['bharatmatrimony fake profile hindi', 'matrimonial site catfishing hindi', 'rishta fraud kaise pata karein'],
    lang: 'hi',
  },
  {
    slug: 'khud-ko-search-karo-hindi',
    title: 'खुद को Google पर Search करो — आपको जो मिलेगा वो डरा देगा',
    hinglish_title: 'Khud Ko Google Par Search Karo — Jo Milega Wo Dara Dega',
    angle: 'Hindi self-trace article. Person discovers their own old profiles, photos, dating accounts still visible. Privacy horror. Wipe My Trace pitch in Hindi. Who can see your digital past.',
    keywords: ['khud ko online search karo', 'apna digital footprint kaise hatayein', 'purana dating profile delete kaise karein'],
    lang: 'hi',
  },

  // ── Antarvasna-style Hindi narratives ──────────────────────────────────────
  {
    slug: 'pati-ka-affair-daftar-mein-hindi',
    title: 'पति का Affair Office में था — "Late Work" का सच जो मुझे 2 साल बाद पता चला',
    hinglish_title: 'Pati Ka Affair Office Mein Tha — "Late Work" Ka Sach 2 Saal Baad Pata Chala',
    angle: 'Antarvasna-style Hindi confession story. Wife narrates how she slowly suspected her husband\'s late nights and office trips. The signs she ignored. How a digital check on a colleague\'s name revealed everything. First-person, intimate, raw Hindi narrative. Ends with TraceThem as the tool she used.',
    keywords: ['pati ka affair kaise pata kare', 'husband office affair hindi', 'pati dhoka de raha hai', 'husband cheating signs hindi'],
    lang: 'hi',
  },
  {
    slug: 'bhabhi-tinder-par-thi-hindi',
    title: 'भाभी Tinder पर थीं — और भैया को कुछ नहीं पता था | एक सच्ची कहानी',
    hinglish_title: 'Bhabhi Tinder Par Thi — Aur Bhaiya Ko Kuch Nahi Pata Tha',
    angle: 'Classic Indian bhabhi affair narrative in Hindi. Intimate family betrayal story. Younger brother accidentally discovers bhabhi\'s Tinder profile. Moral dilemma — tell bhaiya or stay silent. How he verified it was really her. Antarvasna-style confessional tone, emotionally heavy.',
    keywords: ['bhabhi ka affair', 'bhabhi tinder par thi', 'bhabhi cheating story hindi', 'bhabhi dhoka de rahi hai'],
    lang: 'hi',
  },
  {
    slug: 'shaadi-ke-baad-affair-hindi-kahani',
    title: 'शादी के 1 साल बाद पता चला — पत्नी का Affair शादी से पहले से चल रहा था',
    hinglish_title: 'Shaadi Ke 1 Saal Baad Pata Chala — Patni Ka Affair Pehle Se Chal Raha Tha',
    angle: 'Husband discovers wife\'s pre-marriage relationship never ended and continued after marriage. Hindi emotional narrative. The pain of discovering the relationship was a lie from the start. How he found the proof through digital channels. Very popular search angle in India.',
    keywords: ['shaadi ke baad affair pata chala', 'patni ka pehle se affair tha', 'wife old boyfriend affair india hindi', 'shaadi ke baad dhoka'],
    lang: 'hi',
  },
  {
    slug: 'delhi-mein-pati-tinder-par-hindi',
    title: 'Delhi में रहने वाले पति Tinder पर थे — मुझे WhatsApp notification से पता चला',
    hinglish_title: 'Delhi Mein Pati Tinder Par The — WhatsApp Notification Se Pata Chala',
    angle: 'Delhi-specific story. Wife gets a WhatsApp forward about Tinder matches with her husband\'s photo. The shock, verification, confrontation. City-targeted for Delhi NCR audience. Hindi narrative.',
    keywords: ['delhi pati tinder par', 'delhi husband cheating app', 'delhi mein partner check karo', 'delhi relationship fraud'],
    lang: 'hi',
  },
  {
    slug: 'mumbai-rishta-fraud-hindi',
    title: 'Mumbai का वो "Doctor" जो Shaadi.com पर मिला — असल में कुछ और ही निकला',
    hinglish_title: 'Mumbai Ka Wo "Doctor" Jo Shaadi.com Par Mila — Asal Mein Kuch Aur Nikla',
    angle: 'Mumbai girl meets Shaadi.com match claiming to be a doctor. Family verification reveals fraud — fake profession, possibly already married. Mumbai matrimonial fraud is rampant. How to verify any Mumbai rishta before meeting.',
    keywords: ['mumbai matrimonial fraud hindi', 'mumbai shaadi fraud', 'mumbai rishta check karo', 'mumbai doctor fake profile matrimonial'],
    lang: 'hi',
  },
  {
    slug: 'bangalore-tech-boy-double-life',
    title: 'Bangalore का "Software Engineer" — Tinder पर था, Gleeden पर भी, और तीन लड़कियों को Date कर रहा था',
    hinglish_title: 'Bangalore Ka "Software Engineer" — Tinder, Gleeden Par Tha, Teen Ladkiyon Ko Date Kar Raha Tha',
    angle: 'Bangalore IT sector dating fraud story in Hindi. Tech guy maintaining multiple relationships simultaneously across apps. Very common in Bangalore. How his online presence revealed the double life. City-targeted for Bangalore audience.',
    keywords: ['bangalore software engineer cheating', 'bangalore tinder fraud hindi', 'bangalore IT boy dating multiple girls', 'check bangalore boyfriend hindi'],
    lang: 'hi',
  },
  {
    slug: 'hyderabad-nri-dulha-fraud-hindi',
    title: 'Hyderabad का NRI दूल्हा — USA में girlfriend थी, यहाँ शादी कर रहा था',
    hinglish_title: 'Hyderabad Ka NRI Dulha — USA Mein Girlfriend Thi, Yahan Shaadi Kar Raha Tha',
    angle: 'Hyderabad NRI groom fraud. Active girlfriend in the US, simultaneously pursuing arranged marriage in Hyderabad. How the family discovered his social media footprint. City-targeted Hindi story for Hyderabad/Telangana audience.',
    keywords: ['hyderabad nri dulha fraud', 'hyderabad NRI marriage fraud hindi', 'hyderabad rishta check karo', 'NRI dulha Hyderabad verify'],
    lang: 'hi',
  },
  {
    slug: 'jaipur-ladki-catfishing-hindi',
    title: 'Jaipur की उस लड़की ने जो बताया वो सब झूठ था — BharatMatrimony पर हुआ Catfishing',
    hinglish_title: 'Jaipur Ki Us Ladki Ne Jo Bataya Wo Sab Jhooth Tha — BharatMatrimony Catfishing',
    angle: 'Male perspective — Jaipur man gets catfished on BharatMatrimony by a fake female profile. The story of how he was deceived, money lost, dignity hurt. How to verify any match in Jaipur before meeting. City-targeted for Rajasthan audience.',
    keywords: ['jaipur matrimonial fraud hindi', 'jaipur catfishing bharatmatrimony', 'jaipur rishta fake profile', 'rajasthan shaadi fraud'],
    lang: 'hi',
  },
];

// ─── Helpers ──────────────────────────────────────────────────────────────────
function todaySlot() {
  const dateStr = process.env.DATE_OVERRIDE || new Date().toISOString().slice(0, 10);
  const slot = process.env.SLOT_OVERRIDE || (new Date().getUTCHours() < 12 ? 'am' : 'pm');
  return { dateStr, slot };
}

function pickTopic(dateStr, slot) {
  const seed = dateStr.replace(/-/g, '') + (slot === 'am' ? 0 : 1);
  const idx = parseInt(seed) % TOPICS.length;
  return TOPICS[idx];
}

function callGemini(prompt) {
  const apiKey = process.env.GEMINI_API_KEY;
  if (!apiKey) throw new Error('GEMINI_API_KEY not set');

  const body = JSON.stringify({
    contents: [{ parts: [{ text: prompt }] }],
    generationConfig: { maxOutputTokens: 6000, temperature: 1.0 },
  });

  return new Promise((resolve, reject) => {
    const req = https.request({
      hostname: 'generativelanguage.googleapis.com',
      path: `/v1beta/models/gemini-2.0-flash:generateContent?key=${apiKey}`,
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'Content-Length': Buffer.byteLength(body) },
    }, res => {
      let data = '';
      res.on('data', c => data += c);
      res.on('end', () => {
        try {
          const j = JSON.parse(data);
          if (j.error) return reject(new Error(j.error.message));
          resolve(j.candidates[0].content.parts[0].text);
        } catch (e) {
          reject(new Error(`Gemini error: ${data.slice(0, 300)}`));
        }
      });
    });
    req.on('error', reject);
    req.write(body);
    req.end();
  });
}

function buildPrompt(topic, dateStr) {
  const isHindi = topic.lang === 'hi';
  if (isHindi) {
    return `तुम TraceThem (tracethem.online) के लिए एक बेबाक कहानीकार हो। TraceThem एक Indian OSINT tool है — Tinder, Gleeden, Shaadi.com, BharatMatrimony, Grindr, Instagram, OnlyFans समेत 50+ platforms को चुपचाप scan करता है। ₹79 में। Target को कोई खबर नहीं होती।

WRITING STYLE — Antarvasna + Vice India Hindi का मिला-जुला रूप:
- कहानी असली लगनी चाहिए — real names, real city, real tension
- Dialogues ऐसे जैसे actually हुई हो: "उसने कहा था वो office में है, पर उसका Tinder 'Active 2 minutes ago' दिखा रहा था।"
- Emotional betrayal को deeply explore करो — झूठ, उम्मीद का टूटना, रात को अकेले रोना, वो touch जो अब meaningless लगता है
- Sexual tension allowed है — physical closeness का guilt, नजरों का मिलना, जो होना चाहिए था पर नहीं हुआ — but कोई explicit sexual act नहीं
- Hindi + Hinglish naturally mix करो: yaar, saali, bhabhi, dhoka, rishta, sasural, raat bhar, nazar, pal, dil
- कोई judgment नहीं — बस raw, real truth

TOPIC: ${topic.title}
ANGLE: ${topic.angle}
KEYWORDS: ${topic.keywords.join(', ')}
DATE: ${dateStr}

REQUIREMENTS:
- 900-1100 शब्द
- पहले paragraph में ही reader को hook करो — name, city, specific moment
- कम से कम 3-4 real dialogues
- 1-2 Quora India / Reddit IndianRelationships style quotes (name + city)
- TraceThem का mention 1-2 बार natural तरीके से — ad की तरह नहीं
- End में CTA: "tracethem.online पर silent scan करें — ₹79, उन्हें कोई notification नहीं मिलेगी।"
- FAQ section (3-4 Qs): <section class="faq"> → <div class="faq-item"> → <h3> + <p>
- Clean HTML: <h2>, <h3>, <p>, <ul>, <li>
- कोई markdown नहीं, कोई \`\`\`html नहीं

<article> tag से शुरू करें।`;
  }

  return `You are a raw, fearless storyteller for TraceThem (tracethem.online) — an Indian OSINT tool silently scanning 50+ platforms: Tinder, Gleeden, Shaadi.com, BharatMatrimony, Grindr, OnlyFans, LinkedIn, Instagram and more. ₹79. Zero notifications sent.

WRITING STYLE — Antarvasna meets Vice India:
- Write like a real person is confessing. First names, real cities, specific ordinary details that make it feel true (the 11:47pm text, the Swiggy order he placed from a different address, her perfume that wasn't hers)
- Emotional betrayal is the core — the slow realization, the small lies that stack up, the moment it all clicks
- Sexual tension is allowed — the charged glances, the physical distance that grows, the intimacy that disappears, the guilt of desire — but NO explicit sexual acts. The tension before the act, never the act itself
- Real Indian social dynamics: joint family pressure, arranged marriage expectations, "log kya kahenge", the working-couple gap, NRI fraud, office romance, the WhatsApp that wasn't meant for you
- Dialogue must feel real: "She said she was at her mother's. The Uber drop-off was 4 kilometres away."
- Use Hindi words naturally in English text: yaar, dhoka, rishta, bhabhi, sasuraal, shaadi, raat ko, dil, nazar — woven in, not forced

TOPIC: ${topic.title}
ANGLE: ${topic.angle}
KEYWORDS: ${topic.keywords.join(', ')}
DATE: ${dateStr}

REQUIREMENTS:
- 950–1100 words
- Open with a specific person in a specific moment — pull them in by line 2
- Minimum 3-4 real-feeling dialogues
- 1-2 Quora India / r/IndianRelationships quotes with name and city
- Mention TraceThem once or twice as a natural tool, never an ad
- CTA near end: "Run a silent scan at tracethem.online — ₹79. They'll never know you checked."
- FAQ section (3-4 Qs): <section class="faq"> → <div class="faq-item"> → <h3> + <p>
- Clean HTML: <h2>, <h3>, <p>, <ul>, <li>
- NO markdown, NO \`\`\`html

Output ONLY the HTML starting with <article>.`;
}

function escAttr(s) { return s.replace(/&/g,'&amp;').replace(/"/g,'&quot;'); }

function wrapInPage(title, slug, content, topic, dateStr) {
  const isHindi = topic.lang === 'hi';
  const desc = isHindi
    ? `${title} — भारत की असली कहानी। TraceThem से silently verify करें। ₹79, कोई notification नहीं।`
    : `${title} — Real story from India. Silently verify a partner, match, or employee using TraceThem. ₹79, no notification sent.`;
  const htmlLang = isHindi ? 'hi' : 'en';
  const ctaText = isHindi
    ? `Silent scan करें — Tinder, Gleeden, Shaadi & 50+ platforms। <strong>₹79। उन्हें कोई notification नहीं मिलेगी।</strong>`
    : `Run a silent scan — Tinder, Gleeden, Shaadi & 50+ platforms. <strong>₹79. No notification sent to them.</strong>`;
  const ctaBtn = isHindi ? 'अभी Check करें →' : 'Check Now →';

  return `<!DOCTYPE html>
<html lang="${htmlLang}">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>${title} | TraceThem Blog</title>
<meta name="description" content="${escAttr(desc)}">
<meta name="keywords" content="${escAttr(topic.keywords.join(', '))}">
<meta property="og:title" content="${escAttr(title)}">
<meta property="og:description" content="${desc}">
<meta property="og:image" content="${SITE_URL}/blog-og.php?title=${encodeURIComponent(topic.hinglish_title || title)}">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="og:url" content="${SITE_URL}/blog/${slug}.html">
<meta property="og:type" content="article">
<meta name="twitter:card" content="summary_large_image">
<link rel="canonical" href="${SITE_URL}/blog/${slug}.html">
<script type="application/ld+json">
{"@context":"https://schema.org","@type":"BlogPosting","headline":${JSON.stringify(title)},"datePublished":"${dateStr}","author":{"@type":"Organization","name":"TraceThem"},"publisher":{"@type":"Organization","name":"TraceThem","url":"${SITE_URL}"},"description":${JSON.stringify(desc)},"url":"${SITE_URL}/blog/${slug}.html","inLanguage":"${htmlLang}"}
</script>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',sans-serif;background:#0f172a;color:#cbd5e1;line-height:1.8;font-size:16px}
header{background:#0f172a;border-bottom:1px solid rgba(255,255,255,0.07);padding:14px 24px;display:flex;align-items:center;justify-content:space-between}
header a.logo{color:#fff;text-decoration:none;font-weight:700;font-size:15px}
header nav a{color:#94a3b8;font-size:13px;margin-left:20px;text-decoration:none}
header nav a:hover{color:#fff}
main{max-width:720px;margin:0 auto;padding:40px 20px 80px}
h1{color:#f1f5f9;font-size:1.9rem;font-weight:700;line-height:1.3;margin-bottom:14px}
.meta{color:#64748b;font-size:13px;margin-bottom:36px;padding-bottom:20px;border-bottom:1px solid rgba(255,255,255,0.05)}
article h2{color:#e2e8f0;font-size:1.25rem;font-weight:600;margin:36px 0 10px}
article h3{color:#cbd5e1;font-size:1.05rem;font-weight:600;margin:22px 0 8px}
article p{margin-bottom:18px;color:#94a3b8}
article ul,article ol{margin:10px 0 20px 24px;color:#94a3b8}
article li{margin-bottom:8px}
article blockquote{border-left:3px solid #4f46e5;padding:12px 18px;margin:20px 0;background:#1e293b;border-radius:0 8px 8px 0;font-style:italic;color:#a5b4fc}
.cta-box{background:#1e1b4b;border:1px solid #4338ca;border-radius:14px;padding:28px 32px;margin:40px 0;text-align:center}
.cta-box p{color:#a5b4fc;margin-bottom:18px;font-size:1rem}
.cta-box a{background:#4f46e5;color:#fff;padding:13px 32px;border-radius:9px;text-decoration:none;font-weight:700;font-size:15px;display:inline-block;letter-spacing:.01em}
.cta-box a:hover{background:#4338ca}
.read-next{margin-top:48px;padding-top:32px;border-top:1px solid rgba(255,255,255,0.07)}
.read-next h3{color:#94a3b8;font-size:11px;font-weight:700;letter-spacing:2px;text-transform:uppercase;margin-bottom:16px}
.read-next-cards{display:grid;grid-template-columns:1fr 1fr;gap:12px}
.read-next-cards a{display:block;background:#1e293b;border:1px solid rgba(255,255,255,0.07);border-radius:12px;padding:16px 18px;text-decoration:none;color:#a5b4fc;font-size:.88rem;font-weight:600;line-height:1.45;transition:border-color .2s}
.read-next-cards a:hover{border-color:#4f46e5;color:#fff}
.read-next-cards a .arrow{display:block;color:#4f46e5;font-size:18px;margin-bottom:6px}
@media(max-width:600px){.read-next-cards{grid-template-columns:1fr}}
.faq{margin-top:44px;border-top:1px solid rgba(255,255,255,0.07);padding-top:32px}
.faq>h2{color:#e2e8f0;font-size:1.15rem;margin-bottom:20px}
.faq-item{margin-bottom:16px;padding:16px 20px;background:#1e293b;border-radius:10px;border:1px solid rgba(255,255,255,0.05)}
.faq-item h3{color:#c7d2fe;font-size:.95rem;margin-bottom:8px}
.faq-item p{color:#94a3b8;font-size:14px;margin:0}
footer{text-align:center;padding:24px;color:#475569;font-size:13px;border-top:1px solid rgba(255,255,255,0.05);margin-top:40px}
footer a{color:#6366f1;text-decoration:none}
@media(max-width:600px){h1{font-size:1.5rem}main{padding:24px 16px 60px}.cta-box{padding:20px 20px}}
</style>
</head>
<body>
<header>
  <a class="logo" href="${SITE_URL}">🔍 TraceThem</a>
  <nav>
    <a href="${SITE_URL}">Run a Scan</a>
    <a href="${SITE_URL}/blog/">Blog</a>
  </nav>
</header>
<main>
  <h1>${title}</h1>
  <p class="meta">Published ${dateStr} · TraceThem · Public records only · Legal</p>
  ${content}
  <div class="cta-box">
    <p>${ctaText}</p>
    <a href="${SITE_URL}">${ctaBtn}</a>
  </div>
  <div class="read-next" id="read-next"></div>
</main>
<footer>
  &copy; ${new Date().getFullYear()} <a href="${SITE_URL}">TraceThem</a> · <a href="${SITE_URL}/blog/">All Articles</a>
</footer>
</body>
</html>`;
}

function ssh(cmd) {
  return execSync(
    `ssh -i "${getSshKeyFile()}" -p ${SSH_PORT} -o StrictHostKeyChecking=no -o BatchMode=yes ${SSH_USER}@${SSH_HOST} "${cmd}"`,
    { encoding: 'utf8', stdio: ['pipe', 'pipe', 'pipe'] }
  );
}

function scpUpload(localPath, remotePath) {
  execSync(
    `scp -i "${getSshKeyFile()}" -P ${SSH_PORT} -o StrictHostKeyChecking=no -o BatchMode=yes "${localPath}" ${SSH_USER}@${SSH_HOST}:"${remotePath}"`,
    { stdio: 'inherit' }
  );
}

function updateBlogIndex() {
  // Upload PHP reader to extract real og:title from each file
  const readerPhp = `<?php
$dir='${REMOTE_BLOG_DIR}';
$files=glob($dir.'/*.html');
$files=array_filter($files,fn($f)=>basename($f)!=='index.html');
rsort($files);
foreach(array_slice($files,0,100) as $f){
  $h=file_get_contents($f);
  preg_match('/og:title[^>]*content="([^"]+)"/s',$h,$m);
  $title=$m[1]??'';
  preg_match('/(\\d{4}-\\d{2}-\\d{2})/',basename($f),$d);
  $date=$d[1]??'';
  echo basename($f,'.html').'|||'.$title.'|||'.$date."\\n";
}`;
  const readerTmp = path.join(os.tmpdir(), '_blog_reader.php');
  const readerRemote = '/tmp/_blog_reader.php';
  fs.writeFileSync(readerTmp, readerPhp);
  scpUpload(readerTmp, readerRemote);
  fs.unlinkSync(readerTmp);
  const titlesRaw = ssh(`php ${readerRemote} && rm -f ${readerRemote}`).trim();
  if (!titlesRaw) return;
  const items = titlesRaw.split('\n').map(line => {
    const [slug, title, date] = line.split('|||');
    if (!slug) return '';
    const display = title || slug.replace(/-/g,' ');
    return `<li><a href="${slug}.html">${display}${date ? ` <span class="date">${date}</span>` : ''}</a></li>`;
  }).join('\n');

  const html = `<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Blog — TraceThem | Digital Verification Stories & Guides India</title>
<meta name="description" content="Real stories and guides on digital verification in India — partners, matrimonial matches, employees. Hindi and English.">
<link rel="canonical" href="${SITE_URL}/blog/">
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',sans-serif;background:#0f172a;color:#cbd5e1;line-height:1.75}
header{background:#0f172a;border-bottom:1px solid rgba(255,255,255,0.07);padding:14px 24px;display:flex;align-items:center;justify-content:space-between}
header a.logo{color:#fff;text-decoration:none;font-weight:700;font-size:15px}
header nav a{color:#94a3b8;font-size:13px;margin-left:20px;text-decoration:none}
main{max-width:720px;margin:0 auto;padding:48px 20px 80px}
h1{color:#f1f5f9;font-size:1.8rem;font-weight:700;margin-bottom:8px}
.sub{color:#64748b;font-size:14px;margin-bottom:36px}
ul{list-style:none}
li{margin-bottom:0;padding:14px 0;border-bottom:1px solid rgba(255,255,255,0.05)}
li a{color:#a5b4fc;text-decoration:none;font-size:.95rem;font-weight:500;display:block}
li a:hover{color:#fff}
.date{color:#475569;font-size:11px;margin-left:8px;font-weight:400}
footer{text-align:center;padding:24px;color:#475569;font-size:13px;border-top:1px solid rgba(255,255,255,0.05)}
footer a{color:#6366f1;text-decoration:none}
</style>
</head>
<body>
<header>
  <a class="logo" href="${SITE_URL}">🔍 TraceThem</a>
  <nav><a href="${SITE_URL}">Run a Scan</a></nav>
</header>
<main>
  <h1>Blog</h1>
  <p class="sub">Real stories and guides — Hindi &amp; English. Digital verification in India.</p>
  <ul>${items}</ul>
</main>
<footer>&copy; ${new Date().getFullYear()} <a href="${SITE_URL}">TraceThem</a></footer>
</body>
</html>`;

  const tmp = path.join(os.tmpdir(), 'blog-index.html');
  fs.writeFileSync(tmp, html);
  scpUpload(tmp, `${REMOTE_BLOG_DIR}/index.html`);
  fs.unlinkSync(tmp);
  console.log('Blog index updated.');
}

function updateSitemap(newSlug, dateStr) {
  // Fetch all blog posts from server
  const list = ssh(`ls ${REMOTE_BLOG_DIR}/*.html 2>/dev/null | grep -v index.html | sort`).trim();
  const files = list ? list.split('\n').map(f => path.basename(f, '.html')) : [];

  const staticUrls = [
    { loc: 'https://tracethem.online/', lastmod: dateStr, freq: 'weekly', pri: '1.0' },
    { loc: 'https://tracethem.online/answers.html', lastmod: dateStr, freq: 'monthly', pri: '0.8' },
    { loc: 'https://tracethem.online/blog/', lastmod: dateStr, freq: 'daily', pri: '0.9' },
  ];

  const blogUrls = files.map(slug => {
    const datePart = slug.match(/^(\d{4}-\d{2}-\d{2})/)?.[1] || dateStr;
    return { loc: `https://tracethem.online/blog/${slug}.html`, lastmod: datePart, freq: 'monthly', pri: '0.7' };
  });

  const allUrls = [...staticUrls, ...blogUrls];
  const xml = `<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n${
    allUrls.map(u => `  <url>\n    <loc>${u.loc}</loc>\n    <lastmod>${u.lastmod}</lastmod>\n    <changefreq>${u.freq}</changefreq>\n    <priority>${u.pri}</priority>\n  </url>`).join('\n')
  }\n</urlset>\n`;

  const tmp = path.join(os.tmpdir(), 'sitemap.xml');
  fs.writeFileSync(tmp, xml);
  scpUpload(tmp, '/home/u693315873/domains/tracethem.online/public_html/sitemap.xml');
  fs.unlinkSync(tmp);

  // Ping Google
  try {
    https.get('https://www.google.com/ping?sitemap=https://tracethem.online/sitemap.xml');
    https.get('https://www.bing.com/ping?sitemap=https://tracethem.online/sitemap.xml');
  } catch {}

  console.log('Sitemap updated and Google pinged.');
}

function injectReadNext(remoteFile, currentSlug) {
  // Build a PHP file that reads titles + injects Read Next — avoids all shell quoting issues
  const phpCode = [
    '<?php',
    `$dir='${REMOTE_BLOG_DIR}';`,
    `$cur='${currentSlug}';`,
    `$target='${remoteFile}';`,
    `$files=glob($dir.'/*.html');`,
    `$files=array_filter($files,fn($f)=>basename($f)!=='index.html'&&basename($f,'.html')!==$cur);`,
    `rsort($files);`,
    `$cards='';$n=0;`,
    `foreach($files as $f){`,
    `  $h=file_get_contents($f);`,
    `  preg_match('/og:title[^>]*content="([^"]+)"/s',$h,$m);`,
    `  $t=$m[1]??'';$s=basename($f,'.html');`,
    `  $cards.='<a href="'.$s.'.html"><span class="arrow">&#8594;</span>'.htmlspecialchars($t).'</a>';`,
    `  if(++$n>=2)break;`,
    `}`,
    `if(!$cards)exit;`,
    `$block='<div class="read-next"><h3>Read Next</h3><div class="read-next-cards">'.$cards.'</div></div>';`,
    `$h=file_get_contents($target);`,
    `$h=str_replace('<div class="read-next" id="read-next"></div>',$block,$h);`,
    `file_put_contents($target,$h);`,
  ].join('\n');
  const phpTmp = path.join(os.tmpdir(), `_rn_${currentSlug}.php`);
  const phpRemote = `/tmp/_rn_${currentSlug}.php`;
  fs.writeFileSync(phpTmp, phpCode);
  scpUpload(phpTmp, phpRemote);
  fs.unlinkSync(phpTmp);
  ssh(`php ${phpRemote} && rm -f ${phpRemote}`);
}

// ─── Main ─────────────────────────────────────────────────────────────────────
async function main() {
  const { dateStr, slot } = todaySlot();
  const topic = pickTopic(dateStr, slot);
  const slug = `${dateStr}-${topic.slug}`;
  const remoteFile = `${REMOTE_BLOG_DIR}/${slug}.html`;

  // Skip if already published
  try {
    ssh(`test -f ${remoteFile}`);
    console.log(`Already published: ${slug} — skipping.`);
    return;
  } catch {}

  console.log(`[${dateStr} ${slot}] Topic: ${topic.title}`);
  const html = await callGemini(buildPrompt(topic, dateStr));
  const page = wrapInPage(topic.title, slug, html, topic, dateStr);

  const tmp = path.join(os.tmpdir(), `${slug}.html`);
  fs.writeFileSync(tmp, page);
  scpUpload(tmp, remoteFile);
  fs.unlinkSync(tmp);

  injectReadNext(remoteFile, slug);
  updateBlogIndex();
  updateSitemap(slug, dateStr);
  console.log(`Published: ${SITE_URL}/blog/${slug}.html`);
}

main().catch(err => { console.error('Error:', err.message); process.exit(1); });
