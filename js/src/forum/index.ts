import app from 'flarum/forum/app';
import { extend, override } from 'flarum/common/extend';
import DiscussionListState from 'flarum/forum/states/DiscussionListState';

export const SORT = 'forYou';

/** 推荐 is the first tab, and the list shown when none is picked (admin setting) */
function isDefault(): boolean {
  return !!app.forum.attribute('forYouDefault');
}

/**
 * The home page or a tag page: the lists 推荐 is for. Not a search, and not a
 * list of a particular kind (bookmarks, history, a member's discussions …),
 * which keeps the order it was made with.
 */
function isFeed(state: DiscussionListState): boolean {
  if (state.params.q) return false;

  return Object.keys(state.params.filter || {}).every((key) => key === 'tag');
}

/** 最新, picked while 推荐 is the default */
function isPlainLatest(state: DiscussionListState): boolean {
  return isDefault() && isFeed(state) && state.getSort() === 'latest';
}

app.initializers.add('nwnuyhs-for-you', () => {
  // 推荐 in the sort options of the home and tag pages (searches stay by relevance)
  extend(DiscussionListState.prototype, 'sortMap', function (this: DiscussionListState, map: Record<string, any>) {
    if (!isFeed(this)) return;

    const option = { sort: SORT, label: app.translator.trans('nwnuyhs-for-you.forum.sort') };

    if (!isDefault()) {
      map[SORT] = option;
      return;
    }

    // the first key is the default: the URL leaves it out, the list asks for it
    const rest = { ...map };
    Object.keys(map).forEach((key) => delete map[key]);
    map[SORT] = option;
    Object.assign(map, rest);
  });

  // no sort in the URL: ask for 推荐 rather than the API's default (latest)
  override(DiscussionListState.prototype, 'getSort', function (this: DiscussionListState, original: () => string) {
    const sort = original();
    return sort || (isDefault() && isFeed(this) ? SORT : sort);
  });

  // 最新 picked next to a default 推荐 is the forum's own default list: ask for
  // it as such, without a sort, or flarum/sticky doesn't put the pinned
  // discussions on top (it leaves lists sorted by name alone).
  extend(DiscussionListState.prototype, 'requestParams', function (this: DiscussionListState, params: Record<string, any>) {
    if (isPlainLatest(this)) delete params.sort;
  });

  // The page comes with the latest discussions already in it (the server's
  // default list, also what search engines read). For 推荐 that list is not
  // the one asked for: fetch the reader's own instead. Opened at
  // ?sort=latest it is sorted by name, so without the pinned ones on top.
  override(DiscussionListState.prototype, 'loadPage', function (this: DiscussionListState, original: (page?: number) => any, page = 1) {
    if ((this.currentSort() === SORT || isPlainLatest(this)) && (app as any).data?.apiDocument) {
      (app as any).data.apiDocument = null;
    }

    return original(page);
  });
});
