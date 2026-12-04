# For You 推荐（Flarum）

[![MIT license](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)
[![Flarum 2](https://img.shields.io/badge/flarum-2.x-e7672e.svg)](https://flarum.org)

[English](README.md) | 简体中文

给 Flarum 2 加一个**推荐**列表，排序方式参考 X 开源的 "For You" 推荐算法（[xai-org/x-algorithm](https://github.com/xai-org/x-algorithm)）。每次刷新都换一批内容，读者能看到的就不只是最新的几帖。

由 [X Theme](https://x.it6.cc)（一款 X 风格的 Flarum 主题）制作。不装这个主题也能用，任何 Flarum 2 论坛都可以。在线演示：<https://x.it6.cc>。

| 电脑 | 手机 |
| --- | --- |
| <img src="docs/screenshots/desktop.png" alt="电脑端推荐列表" width="560"> | <img src="docs/screenshots/mobile.png" alt="手机端推荐列表" width="260"> |

## 怎么排序

1. **候选**：当前页面能看到的讨论里（同一标签、同样的可见性），取最近活跃的 600 个，再加上回复最多的 100 个。
2. **过滤**：去掉读者自己发的讨论、已忽略的讨论，以及读者隐藏或忽略的标签。例外和 X 一样：读者最近一小时内发的讨论排在列表最上面，发完帖就能看到。
3. **价值分**：按大家对这个讨论的互动加权求和，权重取自 x-algorithm（`home-mixer/params/param.rs`）：

   | 信号 | 权重 |
   | --- | --- |
   | 回复 | 5.0 |
   | 点赞 | 0.708 |
   | 收藏 | 2.118 |
   | 浏览 | 0.274 |
   | 作者回复别人 | 15.0（最多算 3 次） |

   总分再取对数。
4. **乘数**：
   - 新鲜度：每 36 小时减半，最低 0.05，所以好的旧帖也会出现。
   - 新帖：浏览不到 30、发布不到 4 天的讨论 ×1.5，给它们曝光机会。
   - 最近有回复：最近一天有新回复 ×1.25。
   - 关注：关注的作者 ×1.6（ianm/follow-users），关注的标签 ×1.3（fof/follow-tags）。
   - 标签兴趣：读者最常阅读、回复、点赞的标签（近 180 天），最高 ×1.8。
   - 阅读状态：已读完 ×0.3，读过后有新回复 ×1.1。
   - 之前已推过：3 小时内 ×0.05，24 小时内 ×0.3，3 天内 ×0.7。
5. **随机**：×0.8–1.25，每次刷新都不一样。
6. **作者多样性**：同一作者在列表里每多一篇，乘以 `(1 − 0.25) × 0.5^k + 0.25`（x-algorithm 的多样性乘数）。

第一页会生成一批新的 300 个讨论，往下翻读的是同一批（缓存 30 分钟），翻页时不会重复也不会漏。游客按浏览器会话区分。

## 使用

- 讨论列表多一个**推荐**排序。
- 后台设置**默认打开「推荐」**默认开启：推荐排在第一个，也是首页默认列表；关掉后它只是多一个排序选项。
- API：`GET /api/discussions?sort=forYou`，可以带任意筛选（比如 `filter[tag]=…`）。
- 配合 X Theme 时，推荐是第一个标签页；下拉或再点一次「推荐」就换一批。

装了下面这些扩展会用上它们的数据，没装也能正常工作：flarum/likes、fof/bookmarks、ianm/follow-users、fof/follow-tags，以及 X Theme 的浏览数。

## 安装

```sh
composer require nwnuyhs/flarum-for-you
php flarum migrate
php flarum cache:clear
```

然后在后台启用 **For You**。

## 更新

```sh
composer update nwnuyhs/flarum-for-you
php flarum migrate
php flarum cache:clear
```

## 链接

- [源代码](https://github.com/nwnuyhs/flarum-for-you)
- [反馈问题](https://github.com/nwnuyhs/flarum-for-you/issues)
- [X Theme](https://x.it6.cc)

MIT 许可。
