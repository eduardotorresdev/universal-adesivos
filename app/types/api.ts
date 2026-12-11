export type ApiCollectionResponse<T> = {
  data: T[];
};

export type ApiResourceResponse<T> = {
  data: T;
};

export type PaginationMeta = {
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
};

export type ApiPaginatedResponse<T> = {
  data: T[];
  meta: PaginationMeta;
};

export type ApiMessageResponse = {
  message: string;
};
