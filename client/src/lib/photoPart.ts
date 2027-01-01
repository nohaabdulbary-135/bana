/** The chosen photo as a form field: a Blob on the web. */
export const photoPart = async (uri: string): Promise<Blob> => (await fetch(uri)).blob();
