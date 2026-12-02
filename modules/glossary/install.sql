-- ============================================================
-- 黑客松高频英文黑话词典 · 建表 + 初始化词条
-- 目标表：hackathon_glossary（与 Typecho 同库，独立表，不碰任何现有表）
--
-- 当前博客驱动 = SQLite（config.inc.php 里是 Pdo_SQLite）。
-- 下面的 CREATE TABLE 用 SQLite 语法，可直接在本站执行：
--   sqlite3 usr/xdy_blog.db < glossary/install.sql
--
-- 若将来站点换成 MySQL / PostgreSQL，把下面 CREATE TABLE 段替换为对应版本即可，
-- INSERT 语句两者通用（标准 SQL）。
--   MySQL:
--     CREATE TABLE IF NOT EXISTS hackathon_glossary (
--       id INT AUTO_INCREMENT PRIMARY KEY,
--       term VARCHAR(64) NOT NULL,
--       full_form VARCHAR(128),
--       category VARCHAR(32) NOT NULL,
--       zh TEXT NOT NULL,
--       example_en TEXT NOT NULL,
--       example_zh TEXT NOT NULL,
--       sort INT DEFAULT 0,
--       created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
--       UNIQUE KEY uq_glossary_term (term)
--     ) DEFAULT CHARSET=utf8mb4;
--   PostgreSQL:
--     CREATE TABLE IF NOT EXISTS hackathon_glossary (
--       id SERIAL PRIMARY KEY,
--       term VARCHAR(64) NOT NULL UNIQUE,
--       full_form VARCHAR(128),
--       category VARCHAR(32) NOT NULL,
--       zh TEXT NOT NULL,
--       example_en TEXT NOT NULL,
--       example_zh TEXT NOT NULL,
--       sort INT DEFAULT 0,
--       created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
--     );
--
-- 用 INSERT OR IGNORE：可重复执行不报错、不覆盖用户后在页面里新增/修改的词。
-- 想彻底重置成初始词条，先 DROP TABLE hackathon_glossary 再执行本文件。
-- ============================================================

CREATE TABLE IF NOT EXISTS hackathon_glossary (
  id          INTEGER PRIMARY KEY AUTOINCREMENT,
  term        VARCHAR(64)  NOT NULL UNIQUE,
  full_form   VARCHAR(128),
  category    VARCHAR(32)  NOT NULL,
  zh          TEXT         NOT NULL,
  example_en  TEXT         NOT NULL,
  example_zh  TEXT         NOT NULL,
  sort        INT          DEFAULT 0,
  created_at  DATETIME     DEFAULT CURRENT_TIMESTAMP
);

-- ---------------- 产出类 output ----------------
INSERT OR IGNORE INTO hackathon_glossary (term, full_form, category, zh, example_en, example_zh, sort) VALUES
('demo','Demonstration','output','能跑起来给大家看的半成品，黑客松里常指评委能看到东西的最小成果','We need to ship a working demo before the judging starts.','评委来之前我们得交一个能跑的 demo。',1),
('MVP','Minimum Viable Product','output','功能最少但能验证想法是否成立的版本','We cut half the features to get an MVP out by tomorrow morning.','我们砍掉一半功能，就为了明早赶出一个最小可用版本。',2),
('prototype','Prototype','output','粗糙但能摸到的大概样子，用来验证思路，不追求能上线','Let''s prototype the idea in an afternoon, then decide if it''s worth building.','我们用一个下午做个原型，再决定值不值得认真做。',3),
('PoC','Proof of Concept','output','证明「这事技术上能不能成」的一次性验证','This PoC proves we can run the model on-device with no lag.','这个概念验证证明了模型能在本地无卡顿跑起来。',4),
('deliverable','Deliverable','output','到点必须交出去的东西：代码、文档或演示','The only deliverable today is a link to the repo and a 3-minute video.','今天唯一要交的东西就是仓库链接和一段三分钟视频。',5),
('repo','Repository','output','放代码的地方，评委点进去看你到底写了什么','Push it to the repo before midnight, or it doesn''t count.','午夜前推到仓库，不然不算数。',6);

-- ---------------- 动作类 action ----------------
INSERT OR IGNORE INTO hackathon_glossary (term, full_form, category, zh, example_en, example_zh, sort) VALUES
('ship','Ship','action','把东西做完并正式放出去给人用','We ship tonight, bugs and all — there''s no second day.','今晚就发布，有 bug 也照发——没有第二天了。',1),
('deploy','Deploy','action','把代码弄到服务器上让外网能访问','I''ll deploy to the staging server so the judges can click it.','我部署到预发布服务器，评委就能点开看了。',2),
('build','Build','action','编译/打包，把源码变成能运行的东西','The build failed again — someone broke the dependency file.','又编译失败了——有人把依赖文件搞坏了。',3),
('push','Push','action','把本地代码上传到远程仓库','Push your branch first, then I can review it.','先把你的分支推上去，我才能看。',4),
('pull request','Pull Request (PR)','action','请求把自己写的代码合并进主分支，顺带让别人审','Open a pull request and tag me when it''s ready.','提个合并请求，弄好了 @ 我。',5),
('merge','Merge','action','把两条分支的代码合到一起','Don''t merge yet — CI is still red.','先别合并——持续集成还是红的。',6),
('debug','Debug','action','找 bug 并修掉的过程','I spent two hours debugging a typo in the config file.','我花两小时调一个配置文件里的拼写错误。',7),
('crash','Crash','action','程序突然挂掉、退出','The app crashes every time I upload a photo.','每次上传图片应用就崩。',8),
('hotfix','Hotfix','action','临时的紧急修补，先止血再说','We need a hotfix for the login page before demo day.','演示日前得给登录页打个紧急补丁。',9),
('revert','Revert','action','把某次改动撤销回去','Just revert the last commit — it broke everything.','把上一次提交撤了吧——它把全搞崩了。',10),
('rollback','Rollback','action','把线上版本退回上一个能用的状态','Roll back to yesterday''s version; this release is unusable.','退回昨天的版本，这个版本没法用。',11),
('commit','Commit','action','把一次改动正式记进版本库','Commit your changes with a clear message, not "asdf".','提交时写清楚说明，别写「asdf」。',12),
('fork','Fork','action','把别人的仓库复制一份到自己名下改','I forked the template and rewrote the whole backend.','我把模板 fork 过来，后端整个重写了。',13),
('mock','Mock','action','造个假数据/假接口顶替真实服务，先让流程跑通','Mock the API response so we can test the UI today.','先把 API 响应用假数据 mock 掉，今天好测界面。',14);

-- ---------------- AI赛道类 ai ----------------
INSERT OR IGNORE INTO hackathon_glossary (term, full_form, category, zh, example_en, example_zh, sort) VALUES
('Agent','Agent','ai','能自己拆步骤、调工具去完成任务的 AI 程序','Our agent books the meeting and writes the summary by itself.','我们这个智能体会自己订会议、写纪要。',1),
('RAG','Retrieval-Augmented Generation','ai','让 AI 先查资料再回答，少瞎编','We use RAG so the agent answers from our docs, not from hallucination.','用 RAG 让智能体照文档答，别自己瞎编。',2),
('LLM','Large Language Model','ai','大语言模型，能读写文字的 AI 大脑','We swap the LLM for a smaller one to save on latency.','我们换了个小点的模型来降延迟。',3),
('prompt','Prompt','ai','你给 AI 的指令，写得好坏直接决定输出质量','Tweak the prompt until it stops giving generic answers.','调 prompt，直到它不再给那种泛泛的答案。',4),
('token','Token','ai','AI 计费和长度的单位，大致半个词','We hit the token limit halfway through the document.','文档读到一半就撞上 token 上限了。',5),
('multimodal','Multimodal','ai','能同时处理文字、图片、声音等多种输入','A multimodal model can read the whiteboard photo directly.','多模态模型能直接读白板照片。',6),
('fine-tune','Fine-tuning','ai','在通用模型上用自家数据再练一轮，让它更懂你的场景','Fine-tuning on our support logs made it way more accurate.','用我们的客服日志微调后，准确率高多了。',7),
('API','Application Programming Interface','ai','程序之间对话的约定接口','The API rate-limits us after 100 calls a minute.','这个 API 每分钟调用超 100 次就限流。',8),
('SDK','Software Development Kit','ai','厂商打包好的开发工具包，照着接就行','Their SDK saved us a whole day of integration work.','他们的 SDK 省了我们一整天的对接时间。',9),
('hallucination','Hallucination','ai','AI 一本正经地编出不存在的东西','That citation is pure hallucination — check it before we pitch.','那条引用纯属瞎编——路演前查一下。',10),
('quota','Quota','ai','接口/账号的用量额度，用完就得等或付费','We blew through the free quota during the first demo.','第一次演示就把免费额度用光了。',11),
('endpoint','Endpoint','ai','接口的具体访问地址','The endpoint moved — update the config before we deploy.','接口地址换了——部署前把配置改了。',12),
('webhook','Webhook','ai','服务主动回调你的地址，事件一到就推给你','Set up a webhook so we get pinged the moment payment succeeds.','配个 webhook，支付成功那一刻就通知我们。',13),
('latency','Latency','ai','请求发出到收到响应的等待时间','The demo felt slow because of network latency, not the model.','演示卡顿是网络延迟，不是模型的问题。',14);

-- ---------------- 协作节奏类 team ----------------
INSERT OR IGNORE INTO hackathon_glossary (term, full_form, category, zh, example_en, example_zh, sort) VALUES
('standup','Standup','team','每天站着开的短会，快速说昨天做了啥、今天做啥、卡在哪','Keep the standup under 10 minutes — we have code to write.','站会控制在 10 分钟内——我们还有代码要写。',1),
('sync','Sync','team','对齐一下进度和信息，确保大家理解一致','Let''s sync for five minutes before we split up.','分头干活前我们对五分钟。',2),
('blocker','Blocker','team','卡住你没法继续的问题','Any blockers on your side? I can help with the API quota.','你那边有卡点吗？API 额度我帮你搞。',3),
('EOD','End of Day','team','今天下班前，常用来定交付时间','I''ll have the charts ready by EOD.','下班前我把图表弄好。',4),
('ASAP','As Soon As Possible','team','越快越好，通常意味着「现在就要」','We need the login fix ASAP — judges arrive in an hour.','登录问题得赶紧修——评委一小时后到。',5),
('ping','Ping','team','发消息叫一下某人，提醒他看件事','I''ll ping you when the build finishes.','编译完我叫你。',6),
('DM','Direct Message','team','私聊，不在大群里说','I''ll DM you the link so it doesn''t spam everyone.','我把链接私发你，别在大群里刷屏。',7),
('kickoff','Kickoff','team','项目启动会，开场定方向和分工','The kickoff is at 9 — bring your wildest idea.','九点开启动会——带上你最疯的想法。',8),
('retro','Retrospective','team','复盘会，结束后聊哪里做得好、哪里要改','In the retro we agreed to split the frontend work earlier.','复盘时我们定下更早分前端的活。',9);

-- ---------------- 路演评审类 pitch ----------------
INSERT OR IGNORE INTO hackathon_glossary (term, full_form, category, zh, example_en, example_zh, sort) VALUES
('deck','Deck','pitch','演示用的幻灯片一套','Keep the deck to 10 slides — nobody reads paragraphs.','幻灯片控制在 10 页——没人读大段文字。',1),
('pitch','Pitch','pitch','台上那几分钟把项目讲清楚、讲打动人','Your pitch should lead with the problem, not the tech stack.','路演先讲痛点，别先讲技术栈。',2),
('judge','Judge','pitch','评委，决定你名次的人','The judge asked why we picked RAG over a simple database.','评委问我们为什么用 RAG 而不用简单数据库。',3),
('track','Track','pitch','赛道，按主题分组的比赛单元','We signed up for the AI track, not the hardware one.','我们报的是 AI 赛道，不是硬件赛道。',4),
('prize','Prize','pitch','奖金或奖品','The grand prize is big enough to fund a whole semester.','大奖够支撑一整个学期了。',5),
('grant','Grant','pitch','资助/拨款，通常不用还的钱','We won a small grant to keep the project alive after the event.','我们拿了笔小额资助，活动结束后项目能接着做。',6);

-- ---------------- 状态吐槽类 mood ----------------
INSERT OR IGNORE INTO hackathon_glossary (term, full_form, category, zh, example_en, example_zh, sort) VALUES
('burnout','Burnout','mood','累到麻木、提不起劲的那种疲惫','Day two of no sleep — I''m close to burnout.','两天没怎么睡——我快累瘫了。',1),
('all-nighter','All-nighter','mood','通宵熬夜干活','We pulled an all-nighter and shipped at 6 a.m.','我们熬了个通宵，早上六点发的版。',2),
('works on my machine','Works on My Machine','mood','「在我电脑上是好的」，经典甩锅借口','It works on my machine, so I have no idea why the demo failed.','在我电脑上是好的，我真不知道演示怎么就挂了。',3),
('it''s a feature not a bug','It''s a Feature, Not a Bug','mood','把 bug 说成是特意设计的，自我安慰的玩笑','The button does nothing? It''s a feature, not a bug.','按钮点了没反应？这是特性，不是 bug。',4);
