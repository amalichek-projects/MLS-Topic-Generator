-- MLSForums Topic Generator v1 setup.
-- Run after importing sql/schema.sql, saving Settings, and syncing forums from Invision.

-- Recommended settings. API/OpenAI keys must still be saved through the Settings UI because they are encrypted.
UPDATE settings
SET
  site_url = 'https://mlsforums.com',
  author_member_ids = '3,4,5,6,7,8,9',
  posting_mode = 'post_approval',
  generation_mode = 'openai',
  fallback_behavior = 'stop',
  persona_influence = 'medium',
  topics_per_run = 1,
  word_count = 800,
  topic_cooldown_days = 120,
  duplicate_check_enabled = 1,
  enable_image_suggestions = 1,
  enable_video_suggestions = 1,
  enable_mls_match_topics = 1,
  enable_worldcup_topics = 1,
  enable_highlight_topics = 1,
  enable_sportsdb_topics = 0,
  enable_reply_generation = 0
WHERE id = 1;

-- Author personas.
INSERT INTO author_personas (member_id, display_name, persona_key, persona_notes, enabled) VALUES
(3, 'MatchdayMike', 'matchday_mike', 'Focus on match reactions, lineups, tactical changes, player form, managers, referee moments, and what fans noticed during the game.', 1),
(4, 'TransferTracker', 'transfer_tracker', 'Focus on MLS transfer rumors, confirmed signings, roster construction, contract decisions, DP spots, U22 initiative signings, trades, loans, and squad depth.', 1),
(5, 'MLSInsider', 'mls_insider', 'Focus on league-wide MLS news, expansion, stadiums, Apple/TV coverage, scheduling, roster rules, playoffs, and how the league is growing.', 1),
(6, 'SupportersSection', 'supporters_section', 'Focus on supporters culture, chants, tifos, away travel, derby atmosphere, stadium experience, rivalry weeks, and fan reactions.', 1),
(7, 'USMNTFan', 'usmnt_fan', 'Focus on USMNT, American MLS players, youth prospects, World Cup roster debates, player development, and MLS form affecting national-team chances.', 1),
(8, 'CanadianFooty', 'canadian_footy', 'Focus on Canadian MLS clubs, Canada Soccer, CanMNT, Canadian players, CPL connections, and World Cup 2026 interest in Canada.', 1),
(9, 'WorldCupWatcher', 'worldcup_watcher', 'Focus on World Cup 2026, host cities, groups, qualifying, stadiums, travel, US/Canada/Mexico angles, and international soccer storylines.', 1)
ON DUPLICATE KEY UPDATE
  display_name = VALUES(display_name),
  persona_key = VALUES(persona_key),
  persona_notes = VALUES(persona_notes),
  enabled = VALUES(enabled);

-- General MLS forums.
UPDATE forum_intelligence SET enabled=1,
 ai_focus='General Major League Soccer discussion including league news, match reactions, clubs, players, coaches, roster moves, supporters, rivalries, standings, and playoff races.',
 seed_keywords='MLS standings
MLS playoff race
MLS match reactions
Latest MLS match highlights
MLS match previews
MLS rivalries
MLS best players
MLS coaching changes',
 avoid_topics='European club soccer unless directly related to MLS
Unrelated international soccer
Politics unrelated to soccer',
 topic_rules='Focus On:
MLS matches
League-wide MLS discussion
Standings and playoff races
Club form
Players and coaches
MLS rules and roster structure
Supporter talking points

Avoid:
European soccer-only topics
Pure World Cup topics unless MLS players are involved
Politics unrelated to soccer'
WHERE forum_name LIKE '%MLS Discussion%' OR forum_name LIKE '%Major League Soccer%';

UPDATE forum_intelligence SET enabled=1,
 ai_focus='MLS news and rumors including club updates, credible transfer reports, injuries, coaching news, stadium news, league announcements, and roster changes.',
 seed_keywords='MLS rumors
MLS injury updates
MLS coaching news
MLS stadium news
MLS transfer report
MLS roster news',
 avoid_topics='Unverified claims presented as fact
European rumors not tied to MLS
Generic soccer news',
 topic_rules='Focus On:
Credible MLS rumors
Club announcements
Injury updates
Coaching changes
Stadium developments
League announcements
Roster updates

Avoid:
Treating rumors as confirmed
European-only rumors
Unsourced gossip'
WHERE forum_name LIKE '%News%Rumor%' OR forum_name LIKE '%MLS News%';

UPDATE forum_intelligence SET enabled=1,
 ai_focus='MLS matchday discussion including previews, lineups, live reactions, tactics, player performance, referee moments, and post-match takeaways.',
 seed_keywords='MLS match preview
MLS lineup discussion
MLS post match reaction
MLS referee decision
MLS tactical breakdown
MLS player ratings',
 avoid_topics='Long-term transfer speculation
General league business
Non-match topics',
 topic_rules='Focus On:
Match previews
Lineups
Tactics
Player performances
Referee moments
Post-match reactions
Game-changing moments

Avoid:
Pure transfer rumors
Off-topic league business
Old matches unless used for comparison'
WHERE forum_name LIKE '%Matchday%';

UPDATE forum_intelligence SET enabled=1,
 ai_focus='MLS transfers and rosters including rumors, confirmed signings, trades, loans, DP spots, U22 initiative, salary cap implications, roster needs, and depth charts.',
 seed_keywords='MLS transfer rumors
Designated Player spot
U22 initiative signing
MLS roster needs
MLS trade rumor
MLS depth chart',
 avoid_topics='Unrelated European transfer rumors
Rumors stated as confirmed
Pure match recaps',
 topic_rules='Focus On:
MLS transfer rumors
Confirmed signings
Designated Player spots
U22 initiative
Trades and loans
Salary cap implications
Roster depth
Club needs

Avoid:
European-only transfer gossip
Unverified rumors written as fact
Pure matchday reactions'
WHERE forum_name LIKE '%Transfer%' OR forum_name LIKE '%Roster%';

UPDATE forum_intelligence SET enabled=1,
 ai_focus='MLS Cup and playoff discussion including contenders, seeding, knockout matchups, tactical edges, road form, home-field advantage, and championship storylines.',
 seed_keywords='MLS Cup contenders
MLS playoffs seeding
MLS playoff format
MLS knockout round
MLS home field advantage
MLS Cup predictions',
 avoid_topics='Regular-season-only topics without playoff angle
Transfer rumors without playoff impact',
 topic_rules='Focus On:
MLS Cup contenders
Playoff seeding
Knockout matchups
Tactical matchups
Home-field advantage
Road form
Championship predictions

Avoid:
General club news without playoff angle
Unrelated transfer rumors'
WHERE forum_name LIKE '%MLS Cup%' OR forum_name LIKE '%Playoff%';

UPDATE forum_intelligence SET enabled=1,
 ai_focus='World Cup 2026 discussion including host cities, stadiums, schedule, groups, qualifying, travel, USA, Canada, Mexico, MLS players, and tournament storylines.',
 seed_keywords='World Cup 2026 host cities
World Cup 2026 schedule
World Cup 2026 match thread
World Cup 2026 highlights
World Cup 2026 travel
USA World Cup 2026
Canada World Cup 2026
MLS players World Cup',
 avoid_topics='Club-only MLS topics without World Cup angle
Unrelated international tournaments',
 topic_rules='Focus On:
World Cup 2026
Host cities and stadiums
USA, Canada, Mexico storylines
Qualifying
Travel and supporters
MLS players at the World Cup
Tournament schedule and groups

Avoid:
Club-only MLS topics without World Cup angle
European club-only topics'
WHERE forum_name LIKE '%World Cup%';

UPDATE forum_intelligence SET enabled=1,
 ai_focus='USMNT and Canada Soccer discussion including national teams, MLS players, prospects, roster battles, qualifying, friendlies, Gold Cup, Nations League, and World Cup 2026.',
 seed_keywords='USMNT roster battle
CanMNT roster
MLS players USMNT
Canada Soccer World Cup
USMNT prospects
Canadian MLS players',
 avoid_topics='Club-only topics without national-team angle
European-only player news',
 topic_rules='Focus On:
USMNT
Canada Soccer
CanMNT
MLS players in national teams
Prospects
Roster battles
World Cup 2026
Gold Cup and Nations League

Avoid:
Club-only topics without national-team angle
European-only player news unless tied to USA/Canada'
WHERE forum_name LIKE '%USMNT%' OR forum_name LIKE '%Canada Soccer%' OR forum_name LIKE '%CanMNT%';

UPDATE forum_intelligence SET enabled=1,
 ai_focus='Supporters and travel discussion including chants, tifos, away days, stadium atmosphere, rivalries, tailgates, tickets, and fan experiences.',
 seed_keywords='MLS supporters section
MLS away travel
MLS tifo
MLS rivalry atmosphere
MLS stadium experience
MLS chants',
 avoid_topics='Roster analysis without fan angle
TV-only match recaps',
 topic_rules='Focus On:
Supporters culture
Chants and tifos
Away travel
Stadium atmosphere
Rivalries
Tailgates
Tickets and matchday experience

Avoid:
Pure roster analysis
Topics with no fan/supporter angle'
WHERE forum_name LIKE '%Supporter%' OR forum_name LIKE '%Travel%';

UPDATE forum_intelligence SET enabled=1,
 ai_focus='Fantasy MLS and gaming discussion including player picks, matchups, values, captain choices, form, injuries, and MLS-related soccer games.',
 seed_keywords='Fantasy MLS picks
MLS fantasy captain
MLS player values
MLS gaming
EA FC MLS teams
fantasy soccer strategy',
 avoid_topics='Real-life transfer rumors unless fantasy relevant
Unrelated video games',
 topic_rules='Focus On:
Fantasy MLS picks
Captain choices
Player values
Matchups
Injuries and rotation
MLS video games
Soccer gaming with MLS relevance

Avoid:
Unrelated video games
Transfers with no fantasy/gaming angle'
WHERE forum_name LIKE '%Fantasy%' OR forum_name LIKE '%Gaming%';

-- Club forum helper template. Enable and tune recognized club forums.
UPDATE forum_intelligence SET enabled=1,
 ai_focus=CONCAT(forum_name, ' discussion including match reactions, tactics, roster moves, transfers, supporters, rivalries, stadium news, player form, and MLS standings.'),
 seed_keywords=CONCAT(forum_name, ' match reaction\n', forum_name, ' transfer rumors\n', forum_name, ' lineup discussion\n', forum_name, ' playoff chances\n', forum_name, ' supporters'),
 avoid_topics='Other MLS clubs unless directly relevant
General MLS topics without club angle
European soccer not tied to this club',
 topic_rules=CONCAT('Focus On:\n', forum_name, ' matches\n', forum_name, ' roster moves\n', forum_name, ' lineups and tactics\n', forum_name, ' player form\n', forum_name, ' supporters and stadium atmosphere\n', forum_name, ' playoff chances\nRelevant rivalries\n\nAvoid:\nOther MLS clubs unless directly relevant\nGeneral MLS topics without club angle\nEuropean soccer not tied to this club')
WHERE forum_name IN (
'Inter Miami CF','LAFC','LA Galaxy','Seattle Sounders FC','Atlanta United FC','FC Cincinnati','Columbus Crew','Austin FC','Orlando City SC','Minnesota United FC','New York Red Bulls','Nashville SC','Charlotte FC','Philadelphia Union','Portland Timbers','St. Louis CITY SC'
);

-- Keep broad container/off-topic areas disabled by default if they exist.
UPDATE forum_intelligence SET enabled=0 WHERE forum_name LIKE '%MLS Clubs%';
UPDATE forum_intelligence SET enabled=0 WHERE forum_name LIKE '%Off Topic%';
